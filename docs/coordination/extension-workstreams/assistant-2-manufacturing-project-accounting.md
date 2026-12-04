# Assistant 2 — Manufacturing, Factory & Project Accounting

> Last updated: 2026-12-04
> Status: `IN_PROGRESS` — core manufacturing and project workflows implemented; verification and costing policy gaps remain.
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

- Branch HEAD before this checkpoint commit: `5fc93dd0571e448f4017da561b6e05c526903e91`.
- The assistant branch contains a normal two-parent merge commit bringing in the later development base; no merge was made into `development`.
- PR #64: `https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/64`, Draft, target `development`, unmerged.
- No changes to `main` or other assistants' branches.
- Current branch/development divergence must be refreshed from GitHub after restart.

## 3. Capability completion matrix

Percentages are implementation estimates only and are not test-pass claims.

| Capability | Estimated implementation | Remaining work |
|---|---:|---|
| BOM definition, versions, units, yield, scrap, validity and multi-level formulas | 85% | More edge-case and concurrency tests; UI validation for nested alternatives |
| BOM alternatives and per-order selection | 80% | Full nested BOM alternative selection UX |
| Work centers, stations and routing operations | 80% | More workflow and branch-isolation tests |
| Production order lifecycle, reservations, issues, outputs and history | 85% | MySQL 8.4 and concurrency verification; richer operation schedule |
| Separate semi-finished production orders | 70% | Automatic parent/child production-order orchestration is not implemented |
| Direct labor/overhead costs through shared Ledger | 70% | Planned-vs-actual cost sheets, period aggregation and cost variance report |
| Material cost, unit cost, WIP valuation and product profitability | 20% | Blocked pending explicit valuation-policy decision; not implemented as final accounting |
| Projects, parties, contracts, revisions and subcontractors | 85% | Guarantee lifecycle, amendment comparison and contract balance tracking |
| Contract milestone schedule | 80% | Tie milestone due/paid states directly to valuation and settlement history |
| WBS hierarchy and approved weights | 80% | WBS version/change approvals and baseline revisions |
| Weighted physical and financial progress and daily reporting | 85% | Trend reports and planned-vs-actual progress dashboard |
| Valuations, journal posting, corrections and partial settlements | 80% | Full accounting reconciliation, edge-case tests and MySQL verification |
| Private project documents and downloads | 80% | File cleanup on transaction failure and attachment-permission tests |
| RTL React/Inertia screens | 80% | Full browser-level empty/error/loading and interaction verification |
| Tenant/Workspace/Branch auth, finance permissions, audit and idempotency | 80% | Security review and MySQL concurrency proof |
| CI, MySQL 8.4 and full quality evidence | 35% | Latest checks are not confirmed green; GitHub workflow approval/rerun may be required |

Overall implementation estimate: **approximately 75%**. This is not a completion claim.

## 4. Implemented files and architecture

### Database and domain

Migrations:
- `database/migrations/2026_12_04_130000_create_manufacturing_and_project_accounting_tables.php`
- `database/migrations/2026_12_04_140000_add_manufacturing_setup_idempotency.php`
- `database/migrations/2026_12_04_150000_add_project_document_idempotency.php`

The schema uses tenant/workspace composite keys, branch ownership, decimal quantities/amounts, audit metadata and idempotency keys. The WBS self-referencing composite FK was reordered to create the referenced scoped unique key before the self-FK (MySQL requirement).

### Services, controllers and routes

- `app/Services/Manufacturing/ManufacturingService.php`
- `app/Services/Projects/ProjectAccountingService.php`
- `app/Http/Controllers/Manufacturing/ManufacturingController.php`
- `app/Http/Controllers/Projects/ProjectAccountingController.php`
- `routes/manufacturing.php`
- `routes/projects.php`
- Module permissions are registered in `WorkspacePermissionCatalog`.

Manufacturing stock goes through the existing `SharedOperationsService`. Financial transactions and valuation journals go through Lenya's shared Ledger services. No parallel ledger or direct stock-balance mutation was added.

### Frontend

- `resources/js/pages/workspaces/manufacturing/index.tsx`
- `resources/js/pages/workspaces/manufacturing/order.tsx`
- `resources/js/pages/workspaces/projects/index.tsx`
- `resources/js/pages/workspaces/projects/show.tsx`
- `resources/js/pages/workspaces/projects/report.tsx`
- Workspace module entry points are guarded by module permissions.
- Pages are Persian, RTL and responsive.

### Tests

- `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`
- `tests/Feature/Projects/ProjectAccountingWorkflowTest.php`
- `tests/Frontend/Assistant2/extension-contract.test.mjs`
- Frontend contract test is added to `npm run test:frontend:contracts`.

Feature scenarios include shared inventory movements, stock reservations/issues/receipts, BOM alternatives, separate semi-finished orders, tenant isolation, permission denial, WBS weighted progress, contract milestones, shared-ledger valuations, partial settlements and private document idempotency.

## 5. Technical decisions and safeguards

- No inventory valuation method was chosen. Material value, finished-goods unit cost, WIP and product profitability must remain unavailable/unposted until the product owner approves the valuation method and accounts.
- Semi-finished goods are supported using separate production orders. Automatic parent/child order orchestration remains open.
- Quantities and money use exact decimal/string arithmetic; no float arithmetic for persistent values.
- Material reservation, issue, release and receipt use SharedOperations inventory movements. There is no direct stock balance adjustment in manufacturing services.
- Project valuation posting uses the shared Ledger. Corrections reverse original journals instead of mutating posted entries.
- Project budgets, stage budgets and financial progress writes require finance.manage. Financial outputs are masked server-side without finance.view.
- Production and project actions use scoped queries, authorization, audit and idempotency where implemented.

## 6. CI and test evidence

- GitHub Actions was triggered for PR #64.
- The branch-scoped Pint helper workflow was created and a formatter run was observed. It must not be treated as proof that all later PHP edits are formatted.
- Earlier CI runs reported a MySQL migration error for the WBS self-FK ordering; the schema order was corrected.
- Earlier CI runs reported Static checks/test failures. PHP formatting and several source/test fixes were committed afterward, but a green result for the latest branch SHA has **not** been confirmed.
- Some latest GitHub Actions runs reported `action_required`; do not treat queued, skipped, action-required, stale-SHA or failed checks as green.
- Local PHP, Composer, Node/Vite and MySQL 8.4 commands have not been successfully run in this session. Remote CI must be checked on the exact current SHA.
- Tests must not be weakened or deleted to obtain green status.

## 7. Remaining risks and dependencies

1. Product owner must approve inventory valuation method and posting mappings before material costing, WIP and final unit costs.
2. Nested BOM alternative selection and automatic parent/child production-order orchestration remain.
3. Add production cost sheets, planned-vs-actual variance and period reports after costing policy approval.
4. Implement guarantee issuance/expiry/release and contract milestone realization.
5. Add WBS revision/change approvals, baseline comparisons and schedule-variance trends.
6. Confirm settlement/correction accounting edge cases, project-document failure cleanup, cross-tenant access and MySQL concurrency.
7. Run migrations, rollback/reapply and feature tests on MySQL 8.4.
8. Resolve latest GitHub Actions failures and any workflow approvals; verify all checks on the exact branch SHA.

## 8. Latest completed work

- Added BOM item idempotency keys and payload hashes required by the database schema.
- Added per-order BOM alternative selection with unit and ownership checks, quantity factor and cycle validation.
- Added semi-finished production workflow tests using separate production orders.
- Enforced minimum material consumption before order completion and sequential completion of production operations.
- Added overlap protection for operator time logs.
- Added project contract milestone editor and revision milestone display.
- Enforced finance.manage for positive project/stage budgets and nonzero financial progress.
- Added project budget remaining calculation against allocated actual expenses.
- Added private document upload idempotency and file existence assertion.
- Added front-end contract tests to the standard frontend contract command.
- Corrected the WBS self-FK migration ordering and ambiguous tenant/workspace joins.
- Draft PR #64 remains unmerged.

## 9. NEXT ACTION

Refresh exact branch SHA, development SHA, PR #64 and latest workflow runs. Resolve the latest CI failures/action-required approvals, verify the migrations and Feature tests on MySQL 8.4, inspect Frontend contract/build results, then remove the temporary Pint helper workflow after all PHP changes are formatted. Keep PR #64 in Draft and do not merge until the coordinator receives a fully evidenced readiness report.
