# Assistant 2 — Manufacturing, Factory & Project Accounting

> Last updated: 2026-12-05
> Status: `IN_PROGRESS` — manufacturing/project workflows and contract guarantee lifecycle are implemented; end-to-end verification and inventory-costing policy gaps remain.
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

- Current branch HEAD at this checkpoint: `914bcd8c4a0df55bd33507930525967ced2835a0`.
- Current `development` base: `d811ca0c6881a2ab9281a9a030ce6f978f34e58a`; branch is 195 commits ahead and 0 behind.
- Latest manufacturing-routing work adds branch-scoped routing-operation reads and hides labor/overhead rates without finance.view.
- The branch includes the two-parent development integration commit `d1a8e46cc738536fe08e6b92f6c6ea3ae70cce72`; no merge was made into `development`.
- PR #64: `https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/64`, Draft, target `development`, unmerged.
- `main` and other assistants' branches remain untouched.

## 3. Capability completion matrix

Percentages are implementation estimates only and are not test-pass claims.

| Capability | Estimated implementation | Remaining work |
|---|---:|---|
| BOM definition, versions, units, yield, scrap, validity and multi-level formulas | 85% | More edge-case and concurrency tests; UI validation for nested alternatives |
| BOM alternatives and per-order selection | 80% | Full nested BOM alternative selection UX |
| Work centers, stations and routing operations | 88% | MySQL concurrency verification, actual cost policy and full UI interaction coverage |
| Production order lifecycle, reservations, issues, outputs and history | 85% | MySQL 8.4 and concurrency verification; richer operation schedule |
| Separate semi-finished production orders | 70% | Automatic parent/child production-order orchestration is not implemented |
| Direct labor/overhead costs through shared Ledger | 70% | Planned-vs-actual cost sheets, period aggregation and cost variance report |
| Material cost, unit cost, WIP valuation and product profitability | 20% | Blocked pending explicit valuation-policy decision; not implemented as final accounting |
| Projects, parties, contracts, revisions, subcontractors and guarantee lifecycle | 88% | Amendment-to-amendment comparison, broader contract balance reconciliation and guarantee document handling |
| Contract milestone schedule, invoicing and receipts | 90% | Reconciliation edge cases, guarantee-to-milestone relationships and full settlement verification |
| Contract guarantees: issue, cap, expiry, release and audit | 90% | Additional permission, concurrency, MySQL and lifecycle edge-case verification |
| WBS hierarchy and approved weights | 80% | WBS version/change approvals and baseline revisions |
| Weighted physical and financial progress and daily reporting | 85% | Trend reports and planned-vs-actual progress dashboard |
| Valuations, journal posting, corrections and partial settlements | 80% | Full accounting reconciliation, edge-case tests and MySQL verification |
| Private project documents and downloads | 80% | File cleanup on transaction failure and attachment-permission tests |
| RTL React/Inertia screens | 85% | Full browser-level empty/error/loading and interaction verification |
| Tenant/Workspace/Branch auth, finance permissions, audit and idempotency | 83% | Security review and MySQL concurrency proof for guarantee lifecycle and documents |
| CI, MySQL 8.4 and full quality evidence | 45% | Exact current-SHA CI is still running; green results not yet fully confirmed |

Overall implementation estimate: **approximately 80%**. This is an implementation estimate, not a test-pass percentage.

## 4. Implemented files and architecture

### Database and domain

Migrations:
- `database/migrations/2026_12_04_130000_create_manufacturing_and_project_accounting_tables.php`
- `database/migrations/2026_12_04_140000_add_manufacturing_setup_idempotency.php`
- `database/migrations/2026_12_04_150000_add_project_document_idempotency.php`
- `database/migrations/2026_12_04_160000_link_project_valuation_items_to_contract_milestones.php`
- `database/migrations/2026_12_04_170000_create_project_accounting_contract_guarantees.php`

The schema uses tenant/workspace composite keys, branch ownership, decimal quantities/amounts, audit metadata and idempotency keys. The valuation-to-milestone migration has a SQLite-compatible rollback path. The WBS self-referencing composite FK was reordered to create the referenced scoped unique key before the self-FK (MySQL requirement).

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
- Guarantee Feature coverage checks amount caps, idempotent issuance, expiry display, idempotent release and both audit events.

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

## 6. CI and test evidence

- Security audit passed on the prior feature SHA `5d17d82443abeced599e864dd7c8d31ac4d59bfc`; the frontend formatter workflow also succeeded and created formatting commit `914bcd8c4a0df55bd33507930525967ced2835a0`.
- The quality check on the parent SHA failed only its changed-file Oxfmt check for `tests/Frontend/Assistant2/extension-contract.test.mjs`; that formatting change is now committed, but the complete static and build checks on `914bcd8c4a0df55bd33507930525967ced2835a0` still need a push-triggered confirmation.
- The SQLite migration rollback/reapply path including contract guarantees succeeded; the earlier named-FK rollback error was fixed.
- At the last refresh, the MySQL 8.4 full Laravel suite and payment suite on `5d17d82443abeced599e864dd7c8d31ac4d59bfc` were still running. The PR event on `914bcd8c4a0df55bd33507930525967ced2835a0` returned `action_required`; it is not a test result.
- Prior PR workflow runs returned `action_required` for approval; push-triggered branch validation remains the available evidence. Do not treat queued, skipped, action-required, stale-SHA or failed checks as green.
- Local PHP/Composer/Node/Vite/MySQL 8.4 have not been executed in this session; remote CI must be checked against the exact final branch SHA.
- Tests must not be weakened or deleted to obtain green status.

## 7. Remaining risks and dependencies

1. Product owner must approve inventory valuation method and posting mappings before material costing, WIP and final unit costs.
2. Nested BOM alternative selection and automatic parent/child production-order orchestration remain.
3. Add production cost sheets, planned-vs-actual variance and period reports after costing policy approval.
4. Complete guarantee lifecycle verification, amendment comparison and guarantee-document support.
5. Add WBS revision/change approvals, baseline comparisons and schedule-variance trends.
6. Confirm settlement/correction accounting edge cases, project-document failure cleanup, cross-tenant access and MySQL concurrency.
7. Run migrations, rollback/reapply and Feature tests on MySQL 8.4.
8. Resolve remaining GitHub Actions failures/approvals and verify all checks on the exact branch SHA.

## 8. Latest completed work

- Added BOM item idempotency keys and payload hashes required by the database schema.
- Added per-order BOM alternative selection with unit and ownership checks, quantity factor and cycle validation.
- Added semi-finished production workflow tests using separate production orders.
- Enforced minimum material consumption before order completion and sequential completion of production operations.
- Added overlap protection for operator time logs.
- Added project contract milestone editor and revision milestone display.
- Added branch-scoped BOM routing operations, branch/centre/station selection in the manufacturing UI, standard-minute schedule display and finance permission-gating for labor/overhead rates.
- Added tests for routing operation idempotency, calculated planned operation minutes, cross-branch read isolation and redaction of financial rates for members without finance.view.
- Enforced finance.manage for positive project/stage budgets and nonzero financial progress.
- Added project budget remaining calculation against allocated actual expenses.
- Added private document upload idempotency and file existence assertion.
- Linked valuation items to approved contract milestones, enforced milestone caps and added invoicing/receipt/remaining-balance progress to the project dashboard.
- Added contract guarantee records, issue and release services/routes/UI, revision guarantee-cap enforcement, expiry display and audit registry events.
- Added Feature and frontend contract tests for guarantee caps, retry safety, expiry and release audit history.
- Made the milestone foreign-key migration rollback SQLite-compatible.
- Integrated the latest `development` store catalog fix into this work branch through a merge commit; `development` itself was not changed.
- Draft PR #64 remains unmerged.

## 9. NEXT ACTION

Trigger and verify the full push-based CI against the formatter-fixed branch head, including Feature tests, MySQL 8.4 migration/full suite, payment tests, security audit, static checks, frontend contracts and production build. Fix any failures without weakening tests. Then continue the remaining BOM/production costing-policy dependencies, WBS baselines and contract amendment comparisons. Keep PR #64 in Draft and do not merge until the coordinator receives a fully evidenced readiness report.
