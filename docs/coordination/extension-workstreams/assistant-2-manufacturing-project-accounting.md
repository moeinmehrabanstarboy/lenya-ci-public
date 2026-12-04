# Assistant 2 — Manufacturing & Project Accounting Workstream

> Last updated: 2026-12-04
> Status: `IN_PROGRESS` — implementation scope accepted; first vertical slice under construction
> Source of truth: live GitHub branch refs, repository tree, and files fetched from GitHub

## 1. Mission and boundaries

- Owner: Assistant 2 — Manufacturing and Project Accounting
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `assistant-2-manufacturing-project-accounting`
- Base branch: `development`
- Initial base SHA: `be3c587b70ed3875435bda4a919913aec6471b51`
- Synchronized development SHA: `590654287b2f38bb30f2a3d64ec43beac743c18f`
- Branch head before this synchronization: `4acbc14a167cc9d3a16f0c9131b8af7a1db61b36`
- Protected branch: `main` — do not modify.
- Integration owner: project coordinator. This workstream must not merge itself into `development`.
- Never modify another assistant's branch, delete any branch, force-push, or rewrite shared history.

The assigned domain is manufacturing and project accounting. The authoritative scope was received on 2026-12-04. It covers BOM/formula management, production orders and work centers, manufacturing costing and WIP, projects/contracts/subcontractors/valuations, and weighted progress reporting. Each capability is tracked in the matrix below.

## 2. Initial GitHub verification

- Repository visibility: public.
- GitHub integration: read/write permissions confirmed.
- Default branch: `main`.
- `development` HEAD when this branch was created: `be3c587b70ed3875435bda4a919913aec6471b51`.
- The work branch did not exist before setup and was created from the `development` ref.
- The resulting work branch HEAD was verified to equal the recorded base SHA.
- Existing branch `assistant-1-payroll-tax-banking` was observed and left unchanged.
- No `assistant-3-customer-data-integrations` branch was present at initial inspection; no action was taken on it.
- `main` was not changed.

## 3. Capability inventory and completion

| Capability | Status | Completion | Notes |
|---|---|---:|---|
| Manufacturing — BOM, versions, multi-level components, alternatives, yield/scrap and effective dates | `PLANNED` | 0% | No feature implementation yet |
| Production orders, work centers, stages, reservations, material issues/receipts and operators | `PLANNED` | 0% | Must use existing stock movement and availability contracts |
| Manufacturing costing, WIP and variance reporting | `PLANNED` | 0% | No valuation method selected; requires explicit product/accounting decision |
| Projects, contracts, revisions, retentions, guarantees, subcontractors and valuations | `PLANNED` | 0% | No feature implementation yet |
| WBS, weighted approved progress, daily reports and schedule variance | `PLANNED` | 0% | Total progress must use approved weights |
| Cross-module integration, security, audit, idempotency, UI, tests and docs | `PLANNED` | 0% | Reuse shared inventory and financial Ledger |

Overall feature implementation: **0%** at this synchronization checkpoint. Design and code review have started, but no feature commit has been verified.

## 4. Existing relevant architecture discovered

The current development tree already contains reusable financial and operations foundations:

- Models: `CostCenter`, `LedgerEntry`, `LedgerLine`, `FinancialAccount`, `FinancialChartAccount`, `Workspace`, and `Branch`.
- Financial services: `PostFinancialJournalEntry`, `RecordFinancialTransaction`, `ReverseFinancialTransaction`, `CreateCostCenter`, and `ChartOfAccounts`.
- Existing financial routes include `routes/advanced-finance.php` and `routes/business-finance.php`.
- Existing financial UI includes workspace ledger, budgets, analytics, accounts, and reports.
- Operations routes and workspace UI already include catalog, inventory, purchasing, parties, and sales.
- Existing test coverage includes financial ledger transactions, financial accounts, budgets, workspace authorization, branch membership, and branch isolation.

Important architectural observations:

- `LedgerEntry` and `LedgerLine` are immutable after posting.
- `LedgerLine` already supports `cost_center_id` and `chart_account_id`.
- `PostFinancialJournalEntry` is the established path for posting balanced journal transactions.
- `CreateCostCenter` already enforces tenant/workspace authorization, validates branch ownership, prevents duplicate codes, and records an audit event.
- The current repo tree did not show a dedicated manufacturing or project-accounting module during initial keyword/path reconnaissance. This is an observation, not proof that no related behavior exists elsewhere.

## 5. Required implementation standards

For every assigned capability:

1. Map the full business workflow before designing schema.
2. Keep migrations additive, ordered, MySQL 8.4-compatible, and safe for existing user data.
3. Enforce Tenant, Workspace, and Branch ownership in database constraints and backend queries.
4. Use the existing shared ledger; do not create a parallel financial ledger.
5. Store money using suitable decimal precision and never use floating-point arithmetic for monetary values.
6. Apply backend authorization/policies, audit sensitive actions, and idempotency for retryable operations.
7. Deliver the complete React, TypeScript, Inertia, RTL and responsive user workflow with loading, empty, error, and success states.
8. Add unit, feature, tenant-isolation, authorization, concurrency/idempotency, MySQL 8.4, and frontend contract tests as applicable.
9. Run configured formatting, static analysis, build and GitHub Actions checks. Never weaken or remove tests to make checks green.
10. Document operating workflows, permissions, constraints, and recovery behavior.

## 6. Files, migrations, services and routes changed by this workstream

Synchronization checkpoint:

- File updated: `docs/coordination/extension-workstreams/assistant-2-manufacturing-project-accounting.md`.
- No feature migration, model, service, controller, route, UI or test has been committed yet.
- No local PHP, Node or MySQL tests have been executed in this session.

## 7. Verification and environment limitations

- GitHub branch creation and branch HEAD verification: successful.
- Repository tree retrieval: successful; tree was not truncated.
- Relevant existing files were retrieved from the branch for architectural review.
- Local PHP, Composer, Node, Vite, and MySQL commands have not been executed in this session. GitHub API access does not constitute local test execution.
- CI runs will be checked against exact commit SHAs after implementation commits are pushed.

## 8. Open issues and dependencies

- Costing policy for inventory valuation remains an explicit product decision; until decided, inventory material values and final WIP valuation must remain unposted/unavailable.
- Production and project features depend on existing SharedOperations stock movement and Ledger APIs.
- Cross-workstream contracts may depend on the existing operations, inventory, workspace authorization, audit, and financial ledger APIs. These will be verified before use.
- Any schema/API dependency on another assistant's branch must be documented and coordinated; other branches remain untouched.

## 9. Last completed work

- Confirmed repository and GitHub write permissions.
- Confirmed current `development` HEAD and created the dedicated branch from it.
- Confirmed this branch initially contained no pre-existing commits or uncommitted changes because it was newly created at the exact base SHA.
- Inspected relevant model, service, migration, route, UI, and test paths.
- Added this initial durable recovery checkpoint.

## 10. NEXT ACTION

Complete and verify the first committed vertical slice: add additive manufacturing/project schema, exact-decimal and shared-stock service integration, backend permission/audit contracts, then add controllers/routes and real React/Inertia screens. Follow with project financial posting, weighted progress, MySQL 8.4 and cross-tenant/concurrency tests. Do not select an inventory valuation method without product approval.
