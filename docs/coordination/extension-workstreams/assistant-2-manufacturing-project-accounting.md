# Assistant 2 — Manufacturing, Factory & Project Accounting

> Last updated: 2026-12-04
> Status: `IN_PROGRESS` — core verticals implemented; verification and remaining costing/workflow gaps are open.
> Source of truth: GitHub branch refs, commit history, workflow runs, and current branch files.

## 1. Mission and boundaries

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `assistant-2-manufacturing-project-accounting`
- Base branch: `development`
- Protected branch: `main` — untouched.
- Integration owner: project coordinator. No self-merge into `development`.
- Never modify another assistant's branch, delete branches, force-push, or rewrite shared history.

Scope:
1. Manufacturing: BOM/formula versioning, multi-level requirements, alternatives, work centers/stations, production orders, reservations/issues/receipts, operation time, order history, direct costs.
2. Manufacturing costing: direct labor/overhead posting, costing reports, actual-versus-planned costing, WIP and unit cost subject to explicit valuation policy.
3. Project accounting: projects, parties, contracts and revisions, milestones, subcontractors, finance allocations, documents, project reports, valuations and settlements.
4. Project progress: WBS hierarchy, approved weights, weighted physical/financial progress, daily logs, documents and schedule state.

## 2. Branch and recovery state

- Current branch HEAD at the time this checkpoint was prepared: `f1cc00d4c1cbf982a5f33a43ffd9d216fedcdaab`.
- Branch was originally created from `development`; a normal two-parent merge commit brought forward the later `development` commits without changing `development` itself.
- Latest branch status and PR #64 must be refreshed from GitHub after any restart.
- Draft PR: `https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/64` targeting `development`; it is not approved for merge and remains draft until all checks pass.
- The branch-scoped Pint workflow was temporary tooling used to format changed PHP files. Its current presence and most recent workflow result must be verified before removal.
- `main` and other assistants' branches have not been changed.

## 3. Capability completion matrix

Percentages are implementation estimates, not test pass claims.

| Capability | Implementation | Remaining work |
|---|---:|---|
| BOM definition, versions, multi-level formula, yield, scrap and effective dates | 85% | UI/API contract validation; further edge-case and concurrency tests |
| BOM alternatives and per-order alternative selection | 80% | Multi-level nested alternative selection UI and tests |
| Work centers, stations and operation templates | 75% | Full end-to-end UI/test validation |
| Production orders, reservations, material issues, outputs and status lifecycle | 85% | Additional concurrency/retry and MySQL verification |
| Semi-finished goods and multi-stage production | 65% | Current tested workflow uses separate production orders; parent-child orchestration is not implemented |
| Direct labor/overhead/operation cost entries through shared Ledger | 65% | Planned-vs-actual reports and period aggregates remain incomplete |
| Material cost, unit cost, WIP and product profitability | 20% | Blocked until product owner approves inventory valuation method; no FIFO/weighted-average assumption made |
| Projects, parties, contracts, subcontractor agreements and revisions | 80% | Guarantee lifecycle and advanced contractual balance tracking remain |
| Contract milestone payment schedule | 75% | Link milestone realization/actual payments to valuation workflow |
| WBS hierarchy and approved weights | 80% | Versioned WBS change/approval workflow and further nested tree UX |
| Weighted physical and financial progress, daily reports and schedule state | 80% | More historical trend and planned-vs-actual reports |
| Valuations, corrections, partial settlement and shared Ledger | 80% | Further accounting reconciliation and regression coverage |
| Private project documents and downloads | 75% | Attachment retry/storage cleanup and report-level permission tests |
| RTL React/Inertia screens | 75% | Full browser-level interaction/empty/error/loading checks |
| Tenant/Workspace/Branch authorization, audit and idempotency | 75% | Independent security review and MySQL concurrency tests |
| CI, MySQL 8.4 and full verification | 30% | Latest checks not yet confirmed green; approval/rerun may be required |

Overall implementation estimate: **approximately 72%**. This is not a completion claim.

## 4. Implemented files and architecture

### Database and domain
- `database/migrations/2026_12_04_130000_create_manufacturing_and_project_accounting_tables.php`
- `database/migrations/2026_12_04_140000_add_manufacturing_setup_idempotency.php`
- `database/migrations/2026_12_04_150000_add_project_document_idempotency.php`
- Tenant/workspace/branch composite foreign keys, scoped unique keys, decimal columns and idempotency keys.
- Models under `app/Models/Manufacturing*.php` and `app/Models/ProjectAccounting*.php`.

### Services, controllers and routes
- `app/Services/Manufacturing/ManufacturingService.php`
- `app/Services/Projects/ProjectAccountingService.php`
- `app/Http/Controllers/Manufacturing/ManufacturingController.php`
- `app/Http/Controllers/Projects/ProjectAccountingController.php`
- `routes/manufacturing.php`, `routes/projects.php`, registered from `routes/web.php`.
- Workspace permission catalog includes manufacturing and projects view/manage permissions.
- Manufacturing stock operations use `SharedOperationsService`; financial costs/valuations use Lenya's shared financial transaction and journal services. No parallel ledger is created.

### Frontend
- `resources/js/pages/workspaces/manufacturing/index.tsx`
- `resources/js/pages/workspaces/manufacturing/order.tsx`
- `resources/js/pages/workspaces/projects/index.tsx`
- `resources/js/pages/workspaces/projects/show.tsx`
- `resources/js/pages/workspaces/projects/report.tsx`
- `WorkspaceCard.tsx` includes module entry points guarded by permissions.
- `resources/js/types/tenancy.ts` declares module permission props.
- Pages are Persian, RTL and responsive.

### Tests
- `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`: BOM, alternatives, stock movement, reserve/consume/output, semi-finished separate-order workflow, tenant isolation and permission denial.
- `tests/Feature/Projects/ProjectAccountingWorkflowTest.php`: project/contract revisions/milestones, WBS weighted progress, valuation journal, partial settlement, tenant isolation, permission denial and private-document idempotency.
- `tests/Frontend/Assistant2/extension-contract.test.mjs`: frontend/backend contract tests, included in `npm run test:frontend:contracts`.

## 5. Important technical decisions and safeguards

- No inventory valuation method has been selected. Material cost, finished-goods unit cost, WIP valuation and product profitability must remain unavailable/unposted until the product owner approves policy and accounting mappings.
- Semi-finished production is currently supported through separate production orders and stock receipts. Automatic parent/child production-order orchestration is not yet implemented.
- Monetary and quantity arithmetic uses Decimal/string arithmetic; no float arithmetic is used for persisted calculations.
- Production material reservations, issues and outputs go through shared inventory movements. Negative stock and direct balance edits are not part of the production service.
- Posted project valuations use the existing shared Ledger; corrections reverse posted journals rather than editing immutable entries.
- Contract revisions, progress reports, project transactions, valuations, settlements, stock actions and document uploads use idempotency keys and audit records.
- Project financial fields, stage budgets and financial progress values are redacted server-side when `finance.view` is absent. Writes of positive budgets and nonzero financial progress require `finance.manage`.
- Project branch scope is validated on read and write paths.

## 6. CI and test evidence

- GitHub Actions was triggered for PR #64.
- A branch-scoped Pint formatting workflow was run; a formatter commit was observed in the branch history.
- An initial MySQL 8.4 migration failure was traced to the WBS self-referencing composite FK being declared before the referenced composite unique index. The migration was corrected to create the scoped unique key before the self-FK.
- Another schema/service mismatch was corrected: BOM item rows require `idempotency_key` and `payload_hash`, now supplied deterministically for each BOM line.
- Earlier workflow runs reported failures in tests/MySQL/payment checks. Subsequent code changes were made, but a green result for the latest branch SHA has **not** been confirmed.
- Latest workflow runs have required GitHub approval / returned action-required in some runs. Do not mark CI green from queued, skipped, action-required or stale-SHA results.
- Local PHP, Composer, Node/Vite and MySQL 8.4 commands have not been successfully executed in this session. A GitHub Actions run is not a substitute for a local WAMP/MySQL verification.
- Never weaken or remove tests to get a green result.

## 7. Open risks and unresolved work

1. Obtain product-owner approval for inventory valuation method and accounts before implementing material valuation, WIP or final unit costs.
2. Improve nested BOM alternative selection beyond root-level alternatives.
3. Add automatic parent/child production-order orchestration for manufactured semi-finished goods.
4. Add cost sheets and planned-vs-actual production reports, period summaries and WIP report after costing policy is approved.
5. Complete guarantee issuance/expiry/release tracking and contract milestone realization.
6. Add full WBS revision/change approvals, variance against baseline, trend reports and progress attachment UX.
7. Test valuation settlement/correction accounting edge cases and project document orphan-file cleanup under failure.
8. Verify all migrations and composite FKs on MySQL 8.4, including rollback/reapply and the new setup/document idempotency migrations.
9. Resolve latest GitHub Actions failures and action-required approvals. Confirm all checks on the exact branch HEAD and PR #64.
10. Remove temporary Pint workflow after all PHP changes are formatted and checked.

## 8. Latest work completed

- Added dynamic contract milestone editor and showed approved milestone schedules in project revisions.
- Added backend finance permission enforcement for positive project/stage budgets and nonzero financial progress; hid unauthorized UI input.
- Added budget remaining calculation against allocated actual costs.
- Added BOM item idempotency values required by the database schema.
- Added alternative BOM selection and multi-stage semi-finished test coverage.
- Added private document upload idempotency and storage assertion.
- Added frontend contract test suite and wired it into the standard frontend contract command.
- Corrected MySQL WBS self-FK ordering and qualified ambiguous tenant/workspace join predicates.
- Draft PR #64 remains unmerged.

## 9. NEXT ACTION

Refresh the exact branch SHA and PR #64 checks. Run or approve the latest required GitHub Actions workflows; fix every actual static/frontend/MySQL failure on this branch. Then verify all tests on MySQL 8.4, update this checkpoint again, remove the temporary Pint workflow after its purpose is complete, and keep the PR draft until the coordinator receives a fully evidenced readiness report.
