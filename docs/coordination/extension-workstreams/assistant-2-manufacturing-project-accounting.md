# Assistant 2 — Manufacturing, Factory & Project Accounting

> Last updated: 2026-12-06
> Status: `IN_PROGRESS` — core manufacturing and project accounting workflows are implemented. Moving weighted-average inventory valuation and order-level WIP policy have been formally adopted in `docs/product/manufacturing/costing-policy.md`; executable valuation/WIP posting and opening-balance workflow remain implementation gates. Exact-SHA CI is green for 61734d7; WAMP/browser smoke testing remains owner-side.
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

- Latest implementation snapshot before this documentation checkpoint: `ca1485dd492954813a411ac75c7e78a7ee81cb4b`; base `development` SHA: `d811ca0c6881a2ab9281a9a030ce6f978f34e58a`; `main` remains `b76c84292493a9a5f5baa17396952be5247ae864`.
- GitHub compare reports the assistant branch ahead by 799 commits and behind by 0; PR #64 reports 112 changed files. PR #64 remains open, Draft, and mergeable. Re-fetch compare and PR metadata at feature freeze.
- Manufacturing order writes enforce active branch membership for reservation, status transitions, material issue, output, operation status, time logs and direct costs. Branch-specific BOM operations and time-log operators are constrained to the order's branch.
- The branch includes the earlier development integration commit `d1a8e46cc738536fe08e6b92f6c6ea3ae70cce72`; no merge has been made into `development`.
- PR #64: `https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/64`, Draft, target `development`, unmerged.
- `main` and other assistants' branches remain untouched.

## 3. Capability completion matrix

Percentages are implementation estimates only and are not test-pass claims.

| Capability | Estimated implementation | Remaining work |
|---|---:|---|
| BOM definition, versions, units, yield, scrap, validity and multi-level formulas | 90% | Nested BOM availability and usability refinements; validation deferred until feature freeze |
| BOM alternatives and per-order selection | 97% | Nested alternative selection now includes alternatives inside `explode` and `manufacture` child BOMs; child-order creation receives only valid selections for its own BOM and stale selections from inactive branches are filtered. Remaining work: final regression evidence |
| Work centers, stations and routing operations | 99% | Weekly/date-specific calendars support up to four non-overlapping shift windows; conflict-aware allocations use exact start/end timestamps and can split an operation across windows/days; schedule release, idempotency, history and active-reservation protection remain in place |
| Production order lifecycle, reservations, issues, outputs and history | 99% | Recursive parent/child orders, capacity-aware scheduling, immutable plan/release revisions, retry safety and a guard preventing start after capacity release are implemented |
| Separate semi-finished production orders | 94% | Recursive child order creation, reservation/start guards, safe cancellation and propagation of nested child-BOM alternative choices are implemented; remaining operational planning refinements and regression evidence remain |
| Direct labor/overhead costs through shared Ledger | 90% | Per-order and workspace-wide planned-vs-actual conversion-cost summaries are implemented; costing policy still excludes materials/WIP |
| Material cost, unit cost, WIP valuation and product profitability | 20% | Policy adopted: moving weighted average by warehouse/product and order-level actual-cost WIP; executable cost posting, opening valuation and finished-goods cost transfer still need implementation |
| Projects, parties, contracts, revisions, subcontractors and guarantee lifecycle | 97% | Revision rationale/terms, comparison and auditable draft cancellation are implemented; complex contract balance reconciliation needs additional workflow polish |
| Contract milestone schedule, invoicing and receipts | 95% | Milestone caps, invoicing/receipt balances and guarantee-to-milestone linkage are implemented; mixed correction edge cases remain |
| Contract guarantees: issue, cap, expiry, release, private documents and audit | 98% | Core lifecycle and milestone traceability are implemented; final lifecycle review follows feature freeze |
| WBS hierarchy and approved weights | 97% | Draft cloning, versioned stage changes, approval/supersession, draft cancellation and historical report pinning are implemented |
| Weighted physical and financial progress and daily reporting | 99% | Weighted trend, planned-vs-actual progress, immutable rejection evidence, historical item snapshots and explicitly linked/idempotent correction chains are implemented |
| Valuations, journal posting, corrections and partial settlements | 99% | Shared-ledger posting, reversals, partial settlements, draft-correction cancellation, full contract amount caps, cumulative advance recovery and unreleased retention caps across revisions, correction-chain replacement and retry-safe reservations are implemented; final mixed scenario evidence remains |
| Private project documents and downloads | 99% | Tenant/workspace/project-scoped UUID paths, local-disk enforcement, MIME/extension matching, SHA-256 and exact-size verification, an immutable verified temporary byte stream for download, branch authorization and integrity-failure Audit are implemented; adversarial streaming/cleanup regression evidence remains |
| RTL React/Inertia screens | 99% | Capacity forecasts, weekly/date-specific shift editing, schedule start-time input, exact allocation windows/history, contract/WBS draft cancellation, valuation correction release, progress-report review/return, contract cap feedback, BOM alternative validation and project upload progress/errors are visible; final interaction polish remains |
| Tenant/Workspace/Branch auth, finance permissions, audit and idempotency | 92% | Project branch reads now follow supported branch roles; project writes remain branch-manager-only; concurrency and broader adversarial authorization review remain |
| CI, MySQL 8.4 and full quality evidence | Deferred | Per instruction, comprehensive test and CI execution is postponed until feature implementation is frozen; local WAMP/MySQL validation remains pending |

Overall implementation estimate: **approximately 94%**. This is a scope-based engineering estimate, not a test-pass percentage. The policy decision is now documented, but its executable cost-posting workflow, opening valuation and owner-side WAMP/browser smoke test remain.

## 4. Exact-SHA validation evidence

For code head `61734d7a258f64ba55c937fea799b72e1bdd101f` (before the documentation-only policy decision commits):

- GitHub Actions `operations-mysql` completed successfully on MySQL 8.4. The complete Laravel suite reported **551 passed, 1 skipped, 4,225 assertions**.
- The MySQL suite includes independent-process concurrency coverage for inventory adjustments, manufacturing reservations and operator time-log overlap prevention (`tests/Feature/Operations/OperationsConcurrencyTest.php`).
- `tests` quality/build workflow, payment-gateway workflow and security audit all completed successfully.
- The frontend contract checks, TypeScript/static checks and production build completed successfully in the quality workflow.
- This validates the code at `61734d7`; subsequent commits in this branch are documentation-only. Do not interpret this as evidence that the new costing/WIP engine exists; it is not implemented yet.

## 5. Browser and local WAMP handoff

Static source review confirms the Manufacturing and Project Accounting screens use the existing RTL Inertia pages, branch-scoped projections, responsive grid breakpoints and preserve-scroll form submissions. GitHub CI production build and frontend source-contract checks are green. An actual interactive browser session and the owner's local WAMP/MySQL database are not remotely accessible from this environment; therefore the local smoke test cannot honestly be marked complete here. The owner-side smoke test is required after the costing implementation and migration are added.

## 6. Implemented files and architecture

Costing decision: `docs/product/manufacturing/costing-policy.md` adopts perpetual moving weighted-average cost per Tenant + Workspace + Warehouse + Product, and order-level actual-cost WIP with proportional transfer to finished goods. Legacy inventory without a defensible cost basis must be valued through an audited opening document before posting.

### Database and domain

Migrations:
- `database/migrations/2026_12_04_130000_create_manufacturing_and_project_accounting_tables.php`
- `database/migrations/2026_12_04_140000_add_manufacturing_setup_idempotency.php`
- `database/migrations/2026_12_04_150000_add_project_document_idempotency.php`
- `database/migrations/2026_12_04_160000_link_project_valuation_items_to_contract_milestones.php`
- `database/migrations/2026_12_04_170000_create_project_accounting_contract_guarantees.php`
- `database/migrations/2026_12_04_180000_link_guarantees_project_documents.php`
- `database/migrations/2026_12_04_190000_create_project_accounting_wbs_revisions.php`
- `database/migrations/2026_12_04_200000_create_project_accounting_wbs_stage_changes.php`
- `database/migrations/2026_12_04_210000_enforce_wbs_revision_consistency.php`
- `database/migrations/2026_12_05_130000_enforce_contract_guarantee_revision_milestone_scope.php`
- `database/migrations/2026_12_05_140000_enforce_wbs_stage_change_revision_scope.php`
- `database/migrations/2026_12_05_150000_add_work_center_capacity_planning.php`
- `database/migrations/2026_12_05_160000_add_manufacturing_work_center_calendars_and_operation_allocations.php`
- `database/migrations/2026_12_05_170000_create_manufacturing_schedule_revision_history.php`
- `database/migrations/2026_12_05_180000_link_progress_report_corrections.php`
- `database/migrations/2026_12_05_190000_add_project_valuation_retention_release_control.php`
- `database/migrations/2026_12_05_200000_add_project_valuation_payment_notes.php`
- `database/migrations/2026_12_05_210000_add_manufacturing_shift_windows_and_timed_allocations.php`
- `database/migrations/2026_12_05_220000_allow_multiple_daily_operation_shift_allocations.php`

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
- Project document tests simulate an audit failure and verify the private file and database row are cleaned up; branch-scoped listing/download tests verify valid employee access and deny another branch's member.
- Added feature coverage for exact multi-shift allocations, same-day reservation conflict avoidance, invalid overlapping windows, safe date-override changes and cumulative advance carry-forward. These new tests have been authored but are not yet claimed as passing.

Feature scenarios include shared inventory movements, stock reservations/issues/receipts, BOM alternatives, separate semi-finished orders, tenant isolation, permission denial, WBS weighted progress, contract milestones, shared-ledger valuations, partial settlements and private document idempotency.

## 5. Technical decisions and safeguards

- No inventory valuation method was chosen. Material value, finished-goods unit cost, WIP and product profitability must remain unavailable/unposted until the product owner approves the valuation method and accounts.
- Contract guarantees are capped against the approved contract revision's guarantee amount, are idempotent, retain expired/released history, and are released with audit metadata. Guarantee financial amounts are not posted as a parallel Ledger balance.
- Semi-finished goods use separate child production orders with recursive BOM orchestration, parent reservation/start guards and guarded cascade cancellation.
- Quantities and money use exact decimal/string arithmetic; no float arithmetic for persistent values.
- Material reservation, issue, release and receipt use SharedOperations inventory movements. There is no direct stock balance adjustment in manufacturing services.
- Project valuation posting uses the shared Ledger. Corrections reverse original journals instead of mutating posted entries.
- Project budgets, stage budgets and financial progress writes require finance.manage. Financial outputs are masked server-side without finance.view.
- Production and project actions use scoped queries, authorization, audit and idempotency where implemented.
- Production-order writes enforce active branch membership before side effects; operation time logs require the selected operator to belong to the same order branch.
- Project read access now recognizes supported branch staff roles (`branch_manager`, `supervisor`, `employee`, `viewer`) while project write operations remain restricted to `branch_manager` for branch-scoped projects.
- Guarantee supporting documents must belong to the same tenant, workspace and project and are downloaded through the existing private document authorization route.
- Uploaded private project files are deleted if the metadata/audit transaction fails.

## 6. CI and test evidence

- The previous CI baseline recorded earlier in this workstream is historical evidence only and does not certify the current feature branch tip.
- Per coordinator instruction, the complete test and CI validation phase is postponed until feature implementation is frozen. No test-pass claim is made for the latest calendar, scheduling, draft-cancellation or schedule-history commits.
- GitHub Actions may automatically start workflows after branch pushes. Any automatically produced result before feature freeze is preliminary, not the final release validation.
- At feature freeze, run the complete exact-SHA matrix: SQLite migrations and rollback/reapply, MySQL 8.4 full Laravel suite and rollback/reapply, PHP formatting/static checks, ESLint, TypeScript, Oxfmt, frontend contract tests/build, dependency/security audit, payment gateway checks, concurrency and authorization regression tests.
- Local PHP/Composer/Node/Vite/WAMP MySQL 8.4 and browser interaction validation on the user's environment remain outstanding.
- Tests must not be weakened or deleted to obtain green status.
## 7. Remaining risks and dependencies

1. Product owner must approve inventory valuation method and posting mappings before material costing, WIP and final unit costs; no valuation policy has been invented or silently assumed.
2. Complex contract amendment and mixed correction/retention/advance reconciliation need further workflow refinement.
3. Schedule release is permitted only while all operations remain unstarted; the order stays planned/reserved, previous allocations remain historical, and starting is blocked until a new schedule revision is planned.
4. Calendar changes are blocked when they would reduce capacity below active reservations; affected orders must be rescheduled first. Schedule revisions, including releases, are kept in an immutable history table; legacy allocation revisions are backfilled during migration.
5. Production conversion-cost summaries aggregate planned labor/overhead and actual labor/overhead/operation ledger costs across the visible workspace/branch scope; materials and WIP remain excluded.
6. Browser interaction, concurrency, authorization edge-case and complete CI execution are intentionally deferred until feature implementation is frozen.
7. Full local WAMP/MySQL 8.4 validation remains outstanding.

## 8. Latest completed work

- Added explicit source linkage for each corrected progress report. A correction can only target a rejected report from the same project; a unique composite key prevents parallel duplicate corrections, while retries with the same idempotency key return the original correction.
- Correction chains can proceed from the latest rejected correction report. The original source reports and their item snapshots remain immutable and are shown in the project history.
- Added historical progress-report item snapshots scoped to the report's exact project and WBS revision, with finance values redacted for users without finance-view permission.
- Added a correction workflow for rejected reports: the original rejection reason, rejector and timestamp remain visible, and the original stage percentages/notes can be mapped by stage code into a new report against the currently approved WBS.
- Added an independent production schedule revision ledger with immutable `planned` and `cleared` actions; the migration backfills all legacy schedule revisions from existing allocation rows.
- Added idempotent schedule release for unstarted orders. It advances the order revision to release active capacity, preserves allocation/history rows and does not cancel the production order or stock reservations.
- Added a start guard: after a schedule is cleared, production cannot start until a fresh capacity plan is created.
- Added audited cancellation of draft WBS revisions while preserving copied stages and stage-change history.
- Added audited rejection/return of submitted progress reports with mandatory reason, actor and timestamp; source reports remain immutable for correction history.
- Added a dedicated immutable production schedule revision history table and migration backfill for all legacy allocation revisions.
- Added idempotent schedule release for unstarted orders: active allocations are released by advancing the order schedule revision, previous allocation rows remain historical, and the order/stock reservations are not cancelled.
- Starting an order after schedule release is blocked until a fresh capacity plan is created. Schedule release and schedule planning both use the same order/center lock sequence.
- Added audited cancellation of draft WBS revisions while preserving copied stages and stage-change history.
- Added audited rejection/return of submitted progress reports with required reason, actor and timestamp; rejected source reports remain immutable for audit.
- Added precise work-center shift windows (up to four non-overlapping windows per weekday) and date-specific shift overrides, with validation that daily capacity cannot exceed available working minutes.
- Added exact allocation start/end timestamps, multiple same-day segments per operation, conflict-aware gap selection, sequential operation handoff and a guarded unique-index migration; old day-only allocations conservatively block their entire date until rescheduled.
- Added shift-window editors to the manufacturing calendar, start-time input for production scheduling, exact allocation time display and intraday schedule-history summaries.
- Carried advance recovery across contract revisions without double-counting full revised contract totals: the current approved revision defines the cumulative cap, while draft/approved/settled recoveries against all earlier approved/superseded revisions continue consuming it; correction chains replace their source valuation in the same calculation.
- Added capacity-aware production scheduling with weekly work-center calendars, date-specific exceptions, day-level operation-minute allocations, active reservation conflict checks, schedule revisions, retry-safe idempotency and history display.
- Added explicit weekly calendar confirmation before a work center can be scheduled; newly created centers use visible defaults but are not treated as an approved work calendar.
- Prevented calendar edits from reducing day capacity below active allocations; operators must reschedule affected orders first. Date overrides can be reset to the weekly pattern.
- Added audited cancellation of draft contract revisions while preserving their rationale and immutable history.
- Added audited cancellation of draft valuations; canceled correction drafts retain the original valuation reference in a separate field and release the unique correction slot.
- Added BOM item idempotency keys and payload hashes required by the database schema.
- Added per-order BOM alternative selection with unit and ownership checks, quantity factor and cycle validation.
- Extended nested alternative traversal through both exploded and separately manufactured subassemblies. The order form uses the server's current business date and highest effective approved BOM version, shows alternatives in manufactured child BOMs, filters selections from inactive branches, and passes only each child's own eligible selections into recursively created production orders.
- Extended nested alternative traversal through both exploded and separately manufactured subassemblies. The order form uses the server's current business date and highest effective approved BOM version, shows alternatives in manufactured child BOMs, filters selections from inactive branches, and passes only each child's own eligible selections into recursively created production orders.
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
- Fixed a duplicate weekly-calendar insert in work-center creation that conflicted with the unique center/weekday key and rolled back new center registration.
- Added explicit audited retention release: the regular net amount must be fully received first, a mandatory reason is stored, and settlement cannot consume retained amounts until release is recorded. Historical valuations that had already received amounts above net are backfilled as previously released.
- Draft PR #64 remains unmerged.

## 9. Latest work and validation status

- Corrected progress reports now persist `correction_of_id` and expose the source report number in project history. The backend locks the rejected source, verifies project scope/status and blocks a second correction with a different idempotency key.
- Repeating the same correction request returns the existing report; if a correction is itself rejected, a subsequent correction can link to that rejected correction as the next step in the chain.
- Progress-report history now includes its item-level snapshot and WBS revision context. Managers can inspect the rejector, rejection time and mandatory reason, then prefill a new correction report by matching stage codes against the currently approved WBS.
- The rejected source report is not reopened or overwritten; the correction is a new submission with a new idempotency key and recalculated weighted progress on approval.
- Schedule history is now persisted independently of allocation rows, backfilled for all legacy revisions, and includes explicit `planned` and `cleared` actions. Clearing a schedule releases active capacity without deleting prior allocations or cancelling the production order.
- A cleared schedule cannot be followed by production start until it is replanned. Calendar changes remain blocked when they would make active allocations exceed capacity.
- Added draft WBS cancellation and progress-report rejection with mandatory explanation and audit history. Rejected reports are retained as source records for correction.
- Test and full CI execution remain postponed by coordinator instruction until feature implementation is frozen. No passing-test claim is made for current branch tip.
- Schedule revision history is now persisted independently of allocation rows, backfilled for legacy revisions, and includes explicit `planned` and `cleared` actions. Clearing a schedule releases active capacity without deleting prior allocations or cancelling the production order.
- A cleared schedule cannot be followed by production start until it is replanned. Calendar edits and date-override removal remain blocked when they would make active allocations exceed available capacity.
- Added draft WBS cancellation and progress-report rejection with mandatory explanation and audit history. Rejected reports are retained as source records for correction.
- Test and full CI execution remain postponed by coordinator instruction until feature implementation is frozen. No passing-test claim is made for current branch tip.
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
- Backend valuation creation now independently enforces the latest approved revision for every new valuation, even when a caller submits an explicit historical revision ID; only a correction can remain pinned to its source valuation's approved/superseded revision.
- Guarantee records can optionally reference a contract milestone from the same contract revision. The service validates the relationship, the dashboard shows milestone sequence/title, audit metadata retains the milestone reference, and composite foreign keys enforce contract/revision/milestone consistency at database level.
- Feature tests cover service-level cross-revision rejection and direct database attempts to associate guarantees with another contract's revision or another revision's milestone.
- Settlement validates financial-account branch scope and persists actual receipt time. Explicit receipt times are part of the idempotency payload; server-generated times do not break retries. Tests cover overpayment, branch mismatches, settlement timestamp retries, correction retries/reversals and carried-forward guarantee limits.
- Valuations, deductions, settlements and journal lines are normalized to the organization currency precision/rounding mode before posting so the journal remains balanced under zero-decimal currencies.
- Added MySQL parallel-process concurrency tests for duplicate production reservation and WBS revision retries. The expected behavior is one stock reservation and one WBS revision with both requests resolving successfully.
- Audit subject/metadata allowlists include WBS and guarantee milestone identifiers. WBS audit snapshots redact budget values for users without `finance.view`.
- Work-center creation no longer attempts to insert the weekly calendar twice; the duplicate insert violated the unique weekday constraint.
- Project retention is released through a dedicated finance-managed action with a mandatory reason and audit event; payment beyond the net due is rejected until release. The migration preserves pre-existing settlements that had already crossed the net amount.
- The retention-release event is registered in the strict audit subject/metadata allowlists and validates currency, amount, valuation reference and release reason before commit.
- Advance recovery is cumulative against the full revised contract amount: each new revision redefines the total cap, and earlier approved/superseded revision recoveries continue consuming that cap instead of adding each full revision cap together. Correction drafts replace their source valuation in the calculation, and combined advance/retention percentages cannot exceed 100%.
- Settlement notes are persisted, included in retry payload hashes and exposed in the finance-gated payment history with the linked financial account and ledger entry.
- Valuation corrections can now form a linear revision chain: each approved, unreceived correction can itself be corrected; each new approval reverses its direct predecessor journal, and the dashboard identifies the predecessor valuation.
- The project dashboard now derives remaining payable balances and retention-release eligibility server-side with exact decimal arithmetic. Payment selectors hide valuations with no currently payable balance instead of approximating money in the browser.
- Registered and strictly normalized every direct manufacturing/project-accounting service audit event. Fixed missing subject/metadata allowlists for work-center calendars, schedule revisions, contract/WBS cancellation, progress rejection and valuation draft cancellation; also restored omitted approval metadata for contract revision approvals and progress corrections.
- Capacity planning fails closed on incomplete weekly calendars and rejects past date-override changes so historical schedules are not silently rewritten.
- Project branch access now recognizes supported read roles (`branch_manager`, `supervisor`, `employee`, `viewer`, plus legacy `operator`) for the member's assigned branch. Project write actions remain restricted to `branch_manager`; `organization_manager` manages active branches in its own organization.
- Project index and dashboard no longer expose the Workspace-wide party directory to branch-scoped users. Their contract selector only exposes active parties already linked to the authorized project; server validation rejects arbitrary party IDs. New branch-scoped projects require an active branch and cannot be created as Workspace-wide projects.
- Project write controls are permission-gated by both the Workspace permission and an active branch-manager / organization-manager grant; legacy branchless projects remain visible but are writable only by Workspace-wide managers.
- Project index branch options and cost centers are limited to branches the actor can actually manage, while project visibility still includes the actor's read-authorized branches.
- PR #64 remains open and Draft. No merge to `development` or change to `main` was performed.


- New contract valuations are rejected by the backend unless they reference the latest approved revision; historical revisions remain valid only for a correction linked to its source valuation. The latest-revision check occurs after the idempotency lookup so an existing valuation retry still returns the original record after a later amendment.
- Private project document downloads now copy the source into a private `php://temp` stream while computing SHA-256 and byte count. The controller streams that exact verified snapshot instead of reopening the stored path after verification, preventing a file-replacement/content-modification race between integrity check and response.
- Project document integrity failure now records the allowlisted `projects.document.integrity_failed` Audit event for missing/unreadable content, copy failure, size mismatch or SHA-256 mismatch; content mismatch takes precedence in the reason field when both hash and size differ.
- Feature regression tests have been authored for child-BOM alternative propagation/reservation, rejection of new valuations on superseded revisions, idempotent historical valuation retries after amendments and modified private-document integrity. They are authored only and have not been executed on the current HEAD.



## 22. Contract guarantee, currency/date consistency and manufacturing capacity hardening — 2026-12-06

- Contract revision approval now totals active, unexpired guarantees across all earlier approved/superseded revisions and rejects a new guarantee cap lower than those commitments. The sum and revised cap are normalized with the organization's currency precision/rounding policy.
- New guarantee amounts are normalized to organization currency precision before storage and cap comparison; values that round to zero are rejected. The raw accepted amount remains part of the idempotency hash, so replaying the original request resolves the same record after normalization.
- Guarantee issuance now verifies attached private project-document integrity using the existing SHA-256/size-verified private stream path before entering the write transaction, so an integrity-failure Audit is not rolled back with a rejected guarantee. The verified document must belong to the contract's project. Existing idempotency retries return the original record without requiring a changed document to pass a new integrity check.
- Guarantee issuance validates real calendar dates and service-level note bounds; release notes over 500 characters are rejected rather than silently truncated.
- A shared strict `YYYY-MM-DD` validator now covers project dates, contract revision dates and milestone due dates, WBS stage dates, progress and valuation periods, valuation due dates, daily logs and period reports. A placement error initially put the valuation `due_on` validation in the progress-report method; it was corrected so the valuation method defines and persists its own normalized due date.
- Work-center creation, weekly-calendar mutation, date overrides, Service validation and UI now consistently limit total daily capacity to 1,440 minutes. Weekly and date-specific shift windows remain limited to four non-overlapping intervals.
- Regression tests were added/extended for guarantee cap carry-forward, currency rounding/idempotency, invalid guarantee dates, release-note bounds, tampered private guarantee documents, strict project/contract/milestone/WBS/report/daily-log dates and period-report service validation. They are authored but have not been executed.
- Recent implementation commits include `dc906fd6139f7b0d8977e03e3c4a0bde43a997b1` (guarantee cap), `3147a6359ebd7a50c112e6f316dcfa2716898b57` (currency precision), `37400118e9472e8d6bedbf189176fcd9181623ab` and `a0a29aa3f5304ceb7a8bf64f87dc33ec4223050b` (private-document verification and idempotent retry), `eca82ac5b13c8312945abaa1c71b0565c1ecbf6c` (strict date helper), `c57e1f559ee8639ca223baa4b21db3d57ad5cd10` (WBS/daily-log dates), `4541d7410476a8e8bf1cdd09eb1a5033fae5aef9` (valuation due-date correction), `9ba502750d63795022ee7dfef2652d797ffd39d2` (period-report validation), `b1206fd248a76c753ff8fb8ae5f34706a9f81899` and `dd7d09da894284bfdb30fccc2d9ae17c90fae653` (daily capacity limits), and `23d1dbbf901974dc99e9d5b89c3d76485bde3f2b` / `00b338088daa4090b58623dd84675359f29adc1e` (date regressions and duplicate-test cleanup).
- The push-triggered `assistant-2-validation` workflow for snapshot `ca1485dd492954813a411ac75c7e78a7ee81cb4b` was observed in progress; this is automatic GitHub Actions activity and is not final validation evidence. No manual test/build run was started. The final matrix remains reserved for feature freeze.
- PR #64 remains Draft and unmerged. `development` and `main` were not modified. The material valuation/WIP implementation remains blocked on the product owner's explicit inventory valuation policy decision.

## 10. Remaining work and explicit dependencies

1. Final mixed contract amendment/correction/retention/advance reconciliation review. The current revised contract defines the cumulative advance cap; recoveries across prior approved/superseded revisions remain reserved against it, and correction chains replace their source valuation. Approval rejects revisions that would lower the cumulative advance, full contract amount or unreleased retention caps below existing commitments. New valuations are capped against the current full contract amount and cumulative advance/retention allowances; correction chains replace source reservations, historical corrections retain their source revision link, and idempotent retries are excluded from cap sums. Automatically suggested retention is now clamped to the remaining current cap, while manually entered over-limit values remain rejected. Regression coverage exercises total-contract, advance and retention overruns, amendment rejection and default retention clamping; final exact-SHA MySQL and full CI rerun is pending.
2. Targeted UX gaps for nested BOM alternatives and project-document upload feedback are implemented. Final branch-role, storage-failure and browser interaction regression evidence remains for the feature-freeze validation phase.
3. At feature freeze, run the complete exact-SHA validation matrix: SQLite migrations and rollback/reapply, MySQL 8.4 full Laravel suite and rollback/reapply, PHP formatting/static checks, ESLint, TypeScript, Oxfmt, frontend contract tests/build, dependency/security audit, payment gateway checks, concurrency and authorization regression tests.
4. Inventory valuation is an explicit product-owner decision. FIFO, weighted average, WIP capitalization and material unit-cost reporting must remain unimplemented until the policy and posting mappings are approved.
5. Full local WAMP/MySQL 8.4 and browser interaction validation remain outstanding on the user's machine.

Keep PR #64 Draft and unmerged until feature completion and the final validation phase are complete; no merge into `development` or `main` is requested by this assistant.


## 11. Continuation checkpoint — 2026-12-06

- Latest implementation commit: `2cc92ca7a03f5c7611f9de86f002998a6ccb018f` — `fix(manufacturing): honor organization-scoped branch membership`.
- Security review found that manufacturing branch authorization required an `organization_manager` membership row on every target branch, unlike project accounting. The authorization query now recognizes an active organization-manager membership on any branch within the same organization, while retaining direct branch-role rules for other members.
- The target branch is now explicitly required to be active and scoped to the current tenant and workspace before manufacturing access is granted.
- The preceding exact-SHA validation recorded in PR #64 was for `f3a133999594025320d2cea4a371fbd3b58f699d`: MySQL 8.4 suite 542 passed / 1 skipped / 4,108 assertions; SQLite migration regression, frontend contracts/build, static checks, security audit, payment gateway and formatting all passed. Those results do not validate the subsequent authorization fix.
- No tests/build/CI were started for commit `2cc92ca`; they remain reserved for the final validation stage as instructed.
- Final validation must add/verify organization-manager cross-branch access within the same organization, rejection across organizations, and rejection of inactive or foreign-workspace branches. Then rerun the complete SQLite/MySQL 8.4, frontend, security, formatting and CI matrix against the final exact SHA.
- PR #64 remains Draft and unmerged. `development`, `main`, and other assistant branches remain untouched.

## 12. Continuation checkpoint — 2026-12-06

- Implementation snapshot before this documentation update: `4acae8efe29d154ad9eb92185a858f6230d2666d`; comparison to `development@d811ca0c6881a2ab9281a9a030ce6f978f34e58a`: 704 ahead / 0 behind. `main` remains `b76c84292493a9a5f5baa17396952be5247ae864`.
- Organization-manager branch scope now exposes active branches and manufacturing work centers only within the organization tied to the manager's active branch membership. Backend rejects workspace-wide writes without a branch, inactive/foreign-workspace branches, and cross-organization access. A custom Workspace role must still explicitly carry `manufacturing.manage`; no global permission is granted to the built-in `member` role.
- The work-center form now accepts an authorized branch assignment. The manager's available branch list is derived from active direct/organization memberships, and branch scope is revalidated by the service before writes.
- Existing valuation idempotency is resolved before recalculating cumulative contract/advance/retention caps. The retry verifies the stored payload hash, line items, amounts, due date and identity. When the original request omitted `contract_revision_id`, the existing record's revision is retained for retry; superseded WBS stages are accepted only for an existing matching idempotency key. New requests still require the latest approved contract revision and currently approved WBS stages.
- Private project-document delivery now hashes and copies the source into a private `php://temp` stream, verifies exact byte count and SHA-256, then sends that exact verified stream without reopening the storage path. Tampered content, unreadable files, copy failures and inconsistent metadata are audited as `projects.document.integrity_failed`; content tampering is classified as `sha256_mismatch` even when its size also changed.
- Additional regression cases have been authored for organization-manager branch scope, new valuation rejection on superseded revisions, retry of historical valuations after amendments, child-order alternative reservations and private-document integrity. They have not been treated as passing evidence unless a workflow reports success for the exact same SHA.
- GitHub Actions are triggered automatically on branch/PR updates. The current workflow state must be read from Actions for the exact current HEAD; earlier successful format/security runs and previously cancelled test runs do not establish full validation for this snapshot.


## 13. Continuation checkpoint — 2026-12-06

- Added a Feature regression scenario in commit `aa0414102f918b8f38f38be657ff0063a4e9830d`, then removed quota coupling from its fixture in `54bfc27176a92f14fa2383ac896056efb5a376d4` and corrected the expected validation boundary in `f6d1ae348d9edf72ed3a40657929513038ebfabf`.
- The scenario creates a second Workspace and Organization under the same Tenant, grants the organization manager a valid active role in both workspaces, and proves that a branch ID from the first Workspace cannot be used to create a manufacturing work center in the second. It also asserts that no unauthorized work-center row is written.
- The fixture creates the second Workspace/Organization directly to isolate the authorization invariant from subscription quota policy; the production request path still uses the normal workspace, permission, entitlement and branch validators.
- This check is authored but intentionally not executed yet. Comprehensive validation remains reserved for feature freeze. At this snapshot, a push-triggered assistant-2-validation workflow was queued and must not be treated as a final result.
- The data model is one Organization per Workspace; therefore an additional branch from a different Organization cannot exist inside the same Workspace. The relevant isolation test is foreign-Workspace branch-ID rejection, plus inactive-branch rejection and same-Organization cross-branch access. Prior notes requesting a same-Workspace cross-Organization scenario should be interpreted under this structural constraint, not as permission to create multiple Organizations per Workspace.
- Latest code/test commit at this checkpoint: `f6d1ae348d9edf72ed3a40657929513038ebfabf`. Compare currently reports 723 commits ahead / 0 behind `development@d811ca0c6881a2ab9281a9a030ce6f978f34e58a`. PR #64 remains Draft and unmerged; `main` and other assistants' branches were not modified.


## 14. Authorization hardening — inactive organization-manager source branch — 2026-12-06

- Security finding: a branch-scoped `organization_manager` membership could continue granting organization-wide access after the branch on which that membership was recorded became inactive. Checking only the target branch was insufficient; the source membership branch itself must remain active.
- Manufacturing fix: the current branch version of `ManufacturingService.php` adds an active-source-branch predicate to `assertBranchAccess()` and to the membership query used to derive visible organization branches/work centres. The file blob SHA is not a commit identifier, so no commit SHA is claimed for this service change.
- Project-accounting fix: `02fa88cc9efadcfed6aef6d61a7e04329d7714b1` adds the same active-source predicate to project read/write authorization, the project index scope and period-report branch scope.
- Manufacturing regression coverage: `f504bcfdd9ee9e92514bab302fff5174ece5e34b` extends the organization-manager workflow to deactivate the manager's source branch and assert that another still-active peer branch/work centre disappears and writes are rejected. The same test also retains the foreign-workspace branch-ID denial case.
- Project regression coverage: `480f943e32793c010d67d8d5a6d59bd0f05a5e7e` verifies that an organization manager can initially view/manage a project in a peer branch, then loses project-list visibility and dashboard access after the source branch is deactivated.
- Both regression paths are authored only; no local test or final CI pass is claimed. The exact-SHA validation stage must execute them on the final branch head.
- The membership query now consistently requires `branches.status = active` in the authorization methods and the branch-scope discovery queries. A source branch deactivation therefore revokes the organization-wide grant rather than leaving a stale organization capability.
- PR #64 remains Draft and unmerged, targeting `development`. `main`, `development` and other assistant branches remain untouched.


## 15. Valuation correction settlement-state consistency — 2026-12-06

- Found a mismatch between server rules and dashboard presentation: the settlement mutation already rejects an original valuation with a correction child, but the project dashboard still calculated and displayed its old remaining payable balance while that correction existed.
- Service fix `d3c90b42dc22b29637961016e98241a116532c89`: the valuation projection exposes `has_active_correction`; corrected source records now show zero remaining payable and cannot release retention while the correction is active. Cancelling a draft correction clears its active source link and therefore restores the original valuation's balance normally.
- UI fix `808aa6cae8f32ef592c2c384b3565d00d66f263b`: show an explicit status note that the original document is superseded for settlement; the payment selector already filters by server-calculated remaining payable amount, so corrected source rows are no longer selectable.
- Feature regression `38cfe2957ea0e405e4bc38e25e46ae134126134f`: during the multi-milestone correction workflow, assert the original has an active correction, zero remaining payable, cannot release retention, and rejects an attempted receipt.
- Frontend source-contract regression `764b9028564faefd2f7915101f552c7855e962d7`: assert the API projection and UI explanation remain wired together.
- These tests are authored but not executed. The complete exact-SHA validation stage must include the MySQL 8.4 / SQLite project-accounting regression and frontend contract/build checks.


## 16. Payable projection only for eligible valuations — 2026-12-06

- Follow-up review identified a second boundary in the same dashboard projection: a newly-created draft valuation was also shown with a positive remaining-payable number even though the settlement mutation only accepts approved or partially-paid valuations.
- Service update `780e9cfbb7b2da41b5e8fc061b4c5fcf12b1300c` now calculates a positive remaining payable only when the valuation has no active correction and its status is `approved` or `partially_paid`. Draft, cancelled and corrected source records project zero remaining payable.
- Feature test update `8c42e14634eedaa2d006e4d969c4a5f62b1275d7` now asserts that both the corrected original and a not-yet-approved draft correction have zero payable balance; the original also rejects attempted settlement.
- Frontend contract update `6fa4c8f9566584c355e47111f99b71a978890725` requires the eligible-status guard and the linked UI state contract.
- No tests/build/CI pass is claimed for these latest changes; final exact-SHA validation remains pending.


## 17. Operator time-log overlap and concurrency protection — 2026-12-06

- Code review found that the existing operator time-log mutation validated membership and idempotency but did not reject overlapping time entries for the same operator across distinct production orders. This could double-count labor minutes.
- Service fix `f8a17de8f9acd275446ce23d5f37a79c6aa63584` now locks the operator's active Workspace membership row to serialize concurrent time-log writes for that operator within the Workspace; it validates branch-specific operator roles against an active branch; and rejects any interval intersecting a previously recorded interval for the same operator in that Tenant/Workspace.
- The idempotency lookup precedes overlap rejection, so replaying the same key and payload returns the original log without adding actual minutes again. Adjacent intervals whose end/start boundaries are equal remain valid.
- Timestamp parsing is normalized to the application's configured timezone before hashing, comparison and persistence (`6247a04ed15254aeb7171fc846b8e347b8f3e15f`).
- Feature regression `84dcdb6b1591e11b3c51e1c5e87aa084b1234111` covers same-key retry, the no-double-count assertion, an overlapping attempt on another production order, and a valid back-to-back interval.
- Frontend source-contract regression `4e182b707ff93acb4aa2673e36af7179278d5df2` requires the overlap guard, membership lock and regression scenario.
- These scenarios are authored, not executed. Final MySQL 8.4 validation must exercise the row-lock serialization behavior; SQLite and frontend checks remain part of the final matrix.


## 18. Operator time-log index and open-ended interval handling — 2026-12-06

- Added migration `5977d3d41a7e7b14c2da589f2ba917ed97591f11` with the composite index `(tenant_id, workspace_id, operator_user_id, started_at)` used by the overlap query. The migration is guarded for re-application and has a matching rollback; no production rows are rewritten.
- Updated overlap detection in `3b7a0c2698d08afe8470134d5dc80ffe54b2d083` to treat a pre-existing row with a null end time as an open interval that blocks all later overlapping time entries.
- Added regression coverage in `af8bef4acebf4d1a1ab76493024d5e51368a7c6e` that inserts an open-ended time log and confirms an intersecting new entry is rejected.
- These database migration and Feature tests are authored but not executed; final SQLite rollback/reapply and MySQL 8.4 migration/index checks are pending.


## 19. MySQL current-read protection and independent-worker overlap regression — 2026-12-06

- Updated the time-log overlap query to use a locking current read (`FOR UPDATE`) rather than a normal consistent read. This matters under MySQL InnoDB REPEATABLE READ: a competing transaction waiting on the same operator membership must inspect the latest committed log, not an earlier transaction snapshot.
- Service commit: `97e20eda276ff56a10697f22729d7ed1efd0ca0f`.
- Added a true independent-process MySQL concurrency scenario in `OperationsConcurrencyTest`: it prepares two distinct production orders, starts both operations, and launches two Laravel worker processes behind the existing release barrier. Both submit the exact same operator interval to different orders; the expected result is one successful insert, one validation conflict, one stored log, and exactly one operation receiving the 30 minutes.
- Feature test commit: `6e27d9e31735948ce8a57ccbfe8f8405fb66c591`; worker scenario commit: `89b5e85c2b545d67a6dc18b039b720698bbe39b3`.
- The scenario is skipped outside MySQL by the existing concurrency-test setup. It has not been executed; the final MySQL 8.4 run must verify it and investigate any deadlocks, isolation-level or locking differences rather than treating an authored test as proof.


## 20. Branch-scoped operator picker in manufacturing UI — 2026-12-06

- Replaced manual numeric operator-ID entry on the production order page with a required dropdown. It lists only active Workspace members who are eligible operators for this exact order branch; users are displayed by name and internal ID, without returning email or unrelated profile data.
- The service projection returns only `operators.id` and `operators.name`. For branch-specific orders, the query requires an active membership on the exact active branch and one of `branch_manager`, `supervisor`, `employee`, or `operator`. For workspace-wide orders, it lists active Workspace members, matching the branchless service rule.
- Backend projection commit: `47feb8d93489f5ad2e10ef5167563edf5842d3f7`; UI commit: `3c3288a25f223bbb5d2efa6631ccf42dd9ad5d4f`.
- Feature regression `dcdde4d6dc05a8460d1b1a138e6fcfebb2a27162` asserts that the eligible member of the order's branch is present and an employee assigned only to another branch is absent.
- Frontend source-contract regression `872bc4eb46824a838ddc5efdeb5c62259e65f217` asserts that the page consumes the server-projected operator choices and that the MySQL concurrency test/worker remain wired into the project contract.
- These tests are authored but not executed; final Feature/frontend regression runs remain pending.


## 21. Operator-name history presentation — 2026-12-06

- Completed the time-log UI flow so the history displays the operator's name rather than a numeric internal user ID. The service joins the user record only after the order is tenant/workspace/branch-authorized, returning the display name alongside the scoped log rows.
- Service projection commit: `52be66b843b7a52f3d98685b24979020aee1a793`; UI commit: `1be45614341a64dcd704d98789576c46ee4ac112`.
- Feature regression `508577b1869f557fc5b400044f1de74d5256e015` asserts that the order history resolves the recorded operator's name.
- Frontend source-contract regression `53d4a457bf8532889ac9bc34493ddb648150b556` checks the typed operator-name field, display binding, and matching service projection.
- Tests/build are not executed yet; final validation remains pending.


## 22. Private document download regression coverage — 2026-12-06

- Added a positive-path assertion that the bytes returned by `documentDownload()` are exactly the byte sequence already stored in the private local disk and whose digest/size the service verified; the test always closes the verified stream (`c3cdddb23a95e5f6fcffd0b0e71227d22044278f`).
- Added a regression proving that changing a stored private file causes download rejection and writes the `projects.document.integrity_failed` audit event (`8aaeab6ab81df20bfd8af75c251fe20401faf101`).
- Added two named Feature tests that the frontend contract expected but that did not previously exist: `test_private_project_document_download_rejects_modified_file_and_records_integrity_event` and `test_private_project_document_download_is_limited_to_the_assigned_branch`. The latter grants a viewer access only to a different branch and asserts the project document remains inaccessible (`3d6cabfe28d857d1a638828e322581e4d05aed7c`).
- Added the explicit Symfony `NotFoundHttpException` import used by the integrity assertions.
- These test cases are authored only; no PHPUnit, frontend contract, browser, or CI execution is claimed. Final exact-SHA validation remains pending.


## 23. Project test-contract completeness and access boundaries — 2026-12-06

- Cross-checked every `test_...` reference in `tests/Frontend/Assistant2/extension-contract.test.mjs` against the Manufacturing, Project Accounting, Operations Concurrency and Workspace Permission Feature files.
- Found two referenced Project tests missing from the actual Feature class and added them: `test_project_workflow_isolation_rejects_another_tenants_workspace` and `test_member_without_project_management_permission_cannot_create_project`.
- The first creates two independent tenant/workspace contexts and proves that a user under Tenant A cannot resolve Tenant B's Workspace after the current tenant is reset to A. The second verifies that an active Tenant/Workspace member without `projects.manage` cannot create a project and that no project row is written.
- Feature test commit: `80c9d402b328b46016dc1f09845838ba615a5979`.
- Static name reconciliation now returns zero missing test references for the contract file. This is not a PHPUnit/Node test run; execution remains deferred until the feature set is frozen.


## 24. Workspace-wide manufacturing resource write boundary — 2026-12-06

- Extended `test_branch_scoped_organization_manager_cannot_change_workspace_wide_boms` to cover two additional shared-resource boundaries: a branch-scoped organization manager cannot create a work center without a branch, and cannot add a workstation to an existing branchless Workspace-wide center.
- Both negative cases assert that no unauthorized row is written. Existing assertions in the same test already cover workspace-wide BOM creation, alternative insertion, operation insertion and BOM approval.
- Feature test update: `a4cb87fc8a09d4ad5ee1194f3c2a6719e7357eea`.
- These scenarios are authored but not executed; final Feature suite must run them.


## 25. Shared work-center calendar authorization regression — 2026-12-06

- Extended the branch-scoped organization-manager regression to attempt editing a branchless Workspace-wide work center's weekly calendar and adding a date-specific capacity override. Both requests must throw authorization errors before validating or writing their payloads; the Feature test asserts no date-override row is created.
- The same test now covers unauthorized creation of a branchless work center, workstation creation on a branchless center, shared BOM creation, BOM alternatives, BOM operations and BOM approval.
- Feature test update: `55fad9dca0d4ad337d0d792ca7ba940a366ee75e`.
- Authored only; not run. Comprehensive validation remains reserved for final feature freeze.


## 26. Shared work-center capacity access boundary — 2026-12-06

- Code review found that branch-limited users could create branch orders from a BOM containing a Workspace-wide work-center operation and could call the schedule endpoint on an already-created branch order to reserve shared-center capacity. The UI intentionally omits Workspace-wide centers from branch-limited resource lists, so this was a server/UI authorization mismatch.
- Added a shared predicate `canManageWorkspaceWideResources()`, aligned with the existing rule used for editing shared BOMs. Non-workspace-wide roles cannot select a branchless work center on order creation, create an order whose BOM uses a branchless shared center, or plan capacity allocations on a branchless shared center.
- Existing branch-specific work centers remain usable only for orders in the same branch. Workspace-wide roles continue to access branchless centers and may create or schedule orders using them.
- Service fix: `33954767b841c8b530a2bfb7c1be0521ad6500fe`.
- Feature regression extends `test_branch_scoped_organization_manager_cannot_change_workspace_wide_boms`: create a BOM operation on a shared center as the owner; assert the branch manager cannot create a branch order using it; create an owner-authorized order on that same center; then assert the branch manager cannot schedule shared capacity and no schedule revision/allocation is inserted. Feature test commits: `5fc396587cc2c6fe1fe64c0c528f32e234c67ec4` and import correction `3860ca0c35a3570e3a601c3046dce01544f5bc931`.
- Frontend source-contract regression: `81887e738ed3c9e2772616613f26a6f31ef97e5d`.
- Tests are authored but not executed; final MySQL 8.4 and SQLite exact-SHA validation must include the new branch-order and shared-capacity denial cases.


## 27. Branch-scoped order creation and scheduling on shared work centers — 2026-12-06

- Completed both sides of the Workspace-wide work-center boundary: a branch-scoped user cannot create a production order whose BOM uses a branchless shared center, and cannot reserve capacity on a branchless center through `planOrderSchedule` even if an owner created the source order.
- The service now filters branch-specific BOM operation snapshots to the order branch for limited roles; workspace-wide roles retain the prior shared-center behavior. The optional primary `work_center_id` is subject to the same scope check.
- Feature test adds an owner-created shared-center BOM operation, verifies order creation fails for the branch-scoped organization manager with no order row, then creates the order as owner and verifies branch-manager scheduling fails with no revision/allocation rows.
- Current test code uses the already-imported `SharedOperationsService` class name (no fully-qualified namespace expression).
- Service implementation: `33954767b841c8b530a2bfb7c1be0521ad6500fe`; Feature coverage: `5fc396587cc2c6fe1fe64c0c528f32e234c67ec4` and correction `3860ca0c35a3570e3a601c3046dce01544f5bc931`; frontend contract: `81887e738ed3c9e2772616613f26a6f31ef97e5d`.
- Tests are authored but not executed. Exact-SHA SQLite/MySQL 8.4 and frontend validation remain pending.


## 28. Preserve intentional branch-specific BOM routing — 2026-12-06

- Reviewed the existing branch-routing Feature scenario before finalizing shared-center restrictions. A single approved Workspace BOM may intentionally contain separate work-center operations for multiple branches; the production-order snapshot selects only the operation rows whose center belongs to the order's branch (plus a shared branchless center for workspace-wide roles).
- Preserved that behavior. The final restriction is specifically that branch-limited roles cannot use a branchless Workspace-wide center in a new order or schedule allocation. It does not reject other branches' alternative routing rows in the shared BOM.
- Restored the original branch-routing filter in service commit `dbd2a6f6ae4e648f753aabb4f5c3cdbefa808935`; final service content is back to the intended branch-specific selection semantics while retaining shared-center authorization checks.
- The existing Feature regression `test_bom_routing_operations_are_branch_scoped_and_finance_rates_are_hidden` already verifies that orders on a given branch receive the matching branch's operation and not another branch's operation.


## 29. Draft correction cancellation restores source payable balance — 2026-12-06

- Extended the multi-milestone valuation correction Feature scenario to create a draft correction, verify the original valuation is temporarily unpayable, cancel the draft, and then assert the original source valuation's payable balance returns to `80.0000`.
- The test also asserts the cancelled correction is retained for audit/history with `status=cancelled`, `correction_of_id=NULL`, and `cancelled_correction_of_id` pointing to the original. It then creates a fresh correction against that source and continues the approved correction/settlement flow, proving the unique active correction link is reusable.
- Feature test commit: `eb2e214f32741ac026632639644231bb8a573386`.
- Frontend source-contract commit: `5d6872b5177f21b15a120f4eb16490fbba2df1e1`; regex literal escaping correction: `df1df62856f4ab6442609cedee6020c1f21b12a7`.
- This confirms the existing service cancellation logic clears the active link rather than deleting audit history. These tests are authored but not executed.


## 30. Shared inventory manufacturing bridge honors active source-branch membership — 2026-12-06

- A follow-up audit found that `SharedOperationsService` still had an organization-manager branch-scope fallback which joined the manager's source branch membership but did not require that source branch to remain active. This meant an inactive source membership could survive through manufacturing's internal inventory bridge even after ManufacturingService and ProjectAccountingService had revoked organization scope.
- Added `branches.status = active` to the fallback authorization check used by manufacturing stock reserve/consume/output operations (`efe056ffd1e99c191ba6c9c0e167a7fcb3131977`).
- Also aligned Shared Operations' page scope derivation: active membership detection, organization-manager detection, allowed-branch listing and inventory-managed branch listing now join active branch rows, so inactive branch membership rows are not presented as live scopes (`09ea2960fa50b4ed4c1d086e0cfc87e587175fd0`).
- Extended `test_organization_manager_can_manage_active_branches_in_their_organization_only` to create a branch warehouse and stock balance, deactivate the source branch, then attempt manufacturing stock reservation as the organization manager. The expected behavior is an authorization rejection and a preserved `reserved_quantity=0.0000`; no stock is reserved (`445c85b470cf1b503a8b72ded572a54284ef1a40`).
- This closes the shared inventory authorization bypass at the service boundary. The Feature regression is authored but not executed; final MySQL 8.4 / SQLite verification remains required.


## 31. Inventory service branch-scope contract coverage — 2026-12-06

- Added a source-contract assertion linking the inactive-source regression to the Shared Operations service implementation. The contract now checks that the manufacturing stock bridge exists and that active-branch filtering remains present in its scope authorization query (`7c5665463440883211e3a696fa28710e344bf6f6`).
- This is a static source contract, not execution evidence. PHPUnit and frontend contract tests remain pending for the feature-freeze validation phase.

## 13. Material consumption limit and exact variance projection — 2026-12-06

- Manufacturing material issues now enforce a cumulative per-order material-consumption ceiling at the service boundary: consumed quantity plus the new issue cannot exceed the approved BOM requirement, which already includes its authorized scrap allowance.
- The check uses exact decimal arithmetic and runs after idempotency replay resolution, so a valid replay still returns its original issue while a new over-limit issue is rejected before inventory movement.
- Order material projections now include server-computed exact remaining required quantity, any historical over-consumption and remaining scrap allowance. The order page uses the server-calculated remaining quantity for the material selector and shows a visible over-consumption warning instead of silently clamping it away in the browser.
- No inventory valuation method, material cost or WIP posting was introduced. FIFO/weighted-average and related posting mappings remain an explicit product-owner decision.
- Regression tests for the cumulative consumption cap, idempotent retry and historical over-consumption display are reserved for the final feature-freeze validation phase. No tests or builds were manually run for this checkpoint.
- PR #64 remains Draft and unmerged; development, main and other assistant branches remain untouched.

## 14. Net material requirement and authorized scrap — 2026-12-06

- Clarified the distinction between the net BOM input requirement and the gross inventory issue ceiling. `required_quantity` remains the net requirement plus the maximum approved scrap allowance, so reservations and issue caps still protect stock availability.
- Production completion now evaluates usable consumption (`consumed_quantity - scrap_quantity`) against the net requirement (`required_quantity - allowed_scrap_quantity`). A batch with zero actual scrap no longer has to consume its unused scrap reserve merely to complete.
- The unused reservation is released by the existing completion transition. Actual scrap remains bounded by the approved allowance, and the gross issue ceiling is still enforced by the service before any stock movement.
- The manufacturing order page separately shows net requirement, gross issue ceiling, remaining net need, excess usable consumption, remaining issue headroom and remaining scrap allowance using exact decimal values.
- Regression coverage for zero-scrap completion, consumption with documented scrap, incomplete net consumption and stock reservation release is reserved for the final feature-freeze test phase; no test/build was run for this checkpoint.
- The completion guard now performs the net-quantity comparison with the application's exact `Decimal` arithmetic over locked material rows, avoiding SQLite/MySQL differences in SQL decimal expression evaluation.
- The production order table labels the decreasing reservation balance as “remaining reservation” and the consumed figure as total stock issued, matching the underlying inventory movements.

## 15. Final CI findings — TypeScript and real upload fixture bytes — 2026-12-06

- The MySQL 8.4 CI run on `8a5bde1` completed 547 tests successfully and exposed three failures in Project Accounting document/guarantee scenarios. All three reached the private upload integrity check and failed because `UploadedFile::fake()->create()` supplied synthetic size metadata without corresponding persisted PDF bytes. Production integrity verification correctly rejected the mismatch.
- Replaced every PDF fixture in `ProjectAccountingWorkflowTest` with `createWithContent()` and a real PDF-signature payload, so tests exercise the same size/hash/storage contract as an actual upload.
- The same CI run exposed a TypeScript error in the material selector: a decimal string was directly compared to a number. The positivity filter now converts the server-projected decimal string to a number only for the zero/non-zero predicate; quantity arithmetic remains exact on the server.
- These are test-fixture and type-contract corrections. The current head still requires a fresh exact-SHA CI run; prior 547-pass/3-fail results are historical diagnostics, not final pass evidence.

## 16. Frontend source-contract alignment — 2026-12-06

- Exact-SHA frontend contract execution found two stale source patterns: the time-overlap service uses `$overlappingTime` and a scoped locking query rather than a `hasOverlappingTime` helper; contract guarantee document ownership is checked using the project ID returned by `resolvePrivateDocument()` and compared with the locked contract project ID.
- Updated the source contracts to assert the actual time-window predicate and the verified document-project equality guard, preserving the implementation's branch and private-document authorization boundaries.
- This corrects the contract tests only; fresh CI is required to establish their pass status.
- The guarantee document source-contract regex is aligned with the actual fail-closed condition: a document ID must be submitted, the resolved private document must have a verified project ID, and that ID must equal the locked contract project ID.

## 17. Material issue and net-completion regression coverage — 2026-12-06

- Added a feature scenario for a BOM with a 5% authorized scrap allowance: rejects a new issue above the gross 10.5000 ceiling without creating a material issue row; verifies that 9.9000 consumed with 0.1000 recorded scrap is still short of the 10.0000 net requirement; then verifies the additional 0.2000 usable consumption allows completion.
- The same scenario checks the server-projected net remaining quantity, over-consumption, gross remaining issue allowance and remaining scrap allowance using exact four-place decimal values.
- Completion assertions verify that the unused 0.4000 reservation is released through shared inventory and the reservation row transitions to released.
- A second order in the same scenario consumes exactly the 10.0000 net BOM quantity with zero actual scrap; completion succeeds without issuing the unused 0.5000 scrap reserve and releases that reserve. This directly covers the reported zero-scrap completion regression.
- These cases are newly authored regression coverage. They require a passing exact-SHA SQLite/MySQL execution before being treated as verified.
- The service-contract checks account for `compact()` preserving normalized spaces between tokens, avoiding false failures from formatting while keeping the time-window and fail-closed document ownership predicates explicit.
- The branch-scoping source contract now matches Laravel's actual fluent query chain (`whereNotNull(...)->whereIn(...)`) rather than a stale dot separator; the authorization behavior itself was already implemented and unchanged.
- The branch-required-field contract now allows the normalized whitespace emitted by the existing `compact()` helper while still asserting that branch-scoped managers must choose a branch.
- Prevented a second active correction from reaching the database unique constraint: duplicate correction attempts now fail with a field-level validation error, while retries of the same idempotency-key correction remain valid. Added a regression assertion to the milestone correction workflow.


## 18. Inventory valuation and manufacturing WIP implementation — 2026-12-06

- Adopted perpetual moving weighted-average cost per Tenant/Workspace/Warehouse/Product and documented the calculation and functional-currency boundary in `docs/product/manufacturing/costing-policy.md`.
- Added nullable average unit cost and valuation currency to stock balances, immutable unit/total cost snapshots to inventory movements, and an append-only, idempotent order-level WIP ledger with MySQL/SQLite immutability triggers.
- Purchase receipts update moving average from immutable purchase-line cost snapshots. Cross-currency receipts are rejected until an approved FX conversion workflow exists; no implicit currency mixing is allowed.
- Finance-authorized inbound adjustments can carry an explicit cost. Legacy unvalued stock has a separate opening-valuation mode: it records a zero-quantity valuation movement with the approved cost, functional currency, actor and reason without changing physical quantity.
- Manufacturing material issues now require valued stock and post a WIP debit from the actual inventory issue cost. Posted labor, overhead and operation expenses are also debited to WIP; planned rates and time logs alone do not create cost.
- Partial finished-good outputs allocate the current WIP balance across the remaining planned good quantity, credit WIP and receive finished goods at the calculated cost. Completion is rejected while WIP is non-zero.
- Direct warehouse and branch-transit transfers carry the source average cost; sales returns restore the original sale issue cost.
- Added regression coverage for weighted-average purchase receipts, opening valuation, transfer cost carry, material WIP debits, direct-cost capitalization and proportional WIP settlement across partial outputs.
- Initial CI exposed a migration namespace escaping error, which was corrected. A later test run exposed purchase fixtures whose currency differed from the Workspace functional currency; fixtures were corrected to model the intended currency policy. The newest exact-SHA validation is pending; no pass claim is made until all jobs complete.
- Not yet implemented: approved FX conversion, WIP reversal/variance workflow, automated abnormal-scrap accounting, and local WAMP/browser smoke testing.
- PR #64 remains Draft and unmerged. `development`, `main`, and other assistant branches remain untouched; no branches were deleted.


### 18.1 WIP completion controls and UI follow-up

- Production-order detail now displays WIP debit total, credit total, balance and immutable entries only to finance-view users.
- Completion with residual WIP is allowed only after the full planned good output is recorded, with `finance.manage` and a mandatory variance reason; the variance is posted as an append-only WIP credit and audited.
- Completion with unsettled WIP while planned output remains is blocked. Cancellation with non-zero WIP is also blocked.
- Actual conversion costs must be posted before the final planned output so they can be allocated to remaining good units.
- The WIP ledger remains a subledger. General-ledger journal reclassification, reversal workflow, approved FX conversion, abnormal-scrap accounting, and local WAMP/browser smoke testing remain outstanding.
