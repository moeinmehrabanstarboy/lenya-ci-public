# Assistant 2 Progress — Manufacturing, Costing, WIP and Project Accounting

> This file is the durable recovery checkpoint for the `assistant-2-manufacturing-costing` workstream.
> Update it in the same commit as each logical implementation checkpoint.

## Workstream identity

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Dedicated branch: `assistant-2-manufacturing-costing`
- Assigned base commit: `49554381f121d244cc5a21da8985665042eaf0f4`
- Base parent / development SHA at assignment: `77be2108a658aa12c58c828d0fa9e76277bc105c`
- Initial branch HEAD: `49554381f121d244cc5a21da8985665042eaf0f4`
- Latest completed checkpoint: initial progress-plan checkpoint (being created)
- Last validated SHA: none yet; no tests have been run in this work session
- Scope: production/manufacturing, perpetual moving weighted-average costing, legacy stock opening valuation, WIP, shared-ledger posting bridge, and project/contract accounting
- Explicit exclusions: payroll, statutory tax rules, subscription/payment lifecycle, and unrelated workstreams

## Start-state evidence

- The dedicated branch exists and initially points exactly to the assigned base commit.
- The base commit is a child of `development@77be2108a658aa12c58c828d0fa9e76277bc105c`.
- The assigned base commit contains the workstream assignment document and inherits the existing manufacturing, project-accounting, operations inventory, shared ledger, tests, and UI code.
- PR #64 (`feat: manufacturing and project accounting workstream`) was merged into `development` before this workstream branch was created. Its historical report describes extensive manufacturing and project-accounting functionality, but also explicitly lists remaining WIP reversal, abnormal-scrap accounting, and automated production-to-ledger reclassification as incomplete. Its historical test claims are not treated as validation of this branch's HEAD.
- The prior PR report records a successful historical exact-SHA validation on `93e58357fd96d9b87be5cd1f7a0f9cdf3f3b06fd`; this differs from the current assigned base and does not validate this branch.
- No Progress file existed on the assigned branch at start.
- GitHub branch metadata cannot reveal a local machine's working-tree `git status`; no local workspace is available in this session. No reset, clean, overwrite, force-push, or branch deletion has been performed.
- The repository's default branch is `main`; it will not be modified. `development` and every other assistant branch remain outside this workstream's write scope.

## Implementation plan and status

| Area | Status | Notes |
|---|---|---|
| 1. Audit policies, existing code, migrations, tests, routes, permissions and old PRs | In progress | Identify reusable services and all gaps before changing feature code |
| 2. Inventory valuation | Pending audit | Moving weighted average at Tenant + Workspace + Warehouse + Product; four-decimal precision; no fabricated legacy cost |
| 3. WIP and actual-cost capture | Pending audit | Materials, labor, overhead and operations; approved actual costs only |
| 4. Shared-ledger bridge | Pending audit | Reuse shared posting service; atomic, balanced, idempotent and reversible |
| 5. Production/factory workflows | Pending audit | BOM, routing, scheduling, reservations, outputs, scrap and branch scope |
| 6. Project and contracting accounting | Pending audit | Contract revisions, WBS, valuations, advances, retention, guarantees and payment corrections |
| 7. Frontend and reports | Pending audit | Server projections, authorization, RTL, responsiveness and accessible interactions |
| 8. Feature freeze and comprehensive validation | Pending | Exact-SHA MySQL 8.4 / SQLite / migration / concurrency / frontend / security matrix |
| 9. Draft PR to development | Pending | Do not merge; wait for owner approval |

## Completed capabilities

- None newly implemented or independently re-verified in this work session.
- Existing inherited capabilities are not marked complete until their current code and tests have been inspected.

## In-progress capabilities

- Repository and branch inventory.
- Read-through of inherited costing policy, inventory bridge, manufacturing WIP and project-accounting services.
- Test and workflow evidence reconciliation.

## Remaining capabilities (initial inventory; refine after audit)

- Verify moving-weighted-average behavior under receipt/issue/return/transfer concurrency and four-decimal rounding.
- Verify authorized legacy opening valuation without changing physical quantity and without zero/catalog-price fallback.
- Verify immutable cost snapshots and no cross-tenant/workspace/warehouse/product leakage.
- Verify WIP journal lifecycle: actual-cost debit, partial/final output credit, unresolved balance, close guards, reversal and retry idempotency.
- Complete or verify production-to-general-ledger postings using only the shared ledger service.
- Complete approved scrap/variance treatment without inventing policy thresholds or accounts.
- Verify currency handling and fail-closed behavior when a valid FX rate is unavailable.
- Verify factory workflows and branch-level permission boundaries.
- Verify contract amendment, partial settlement, advance recovery, retention, guarantees, WBS and valuation correction/reversal flows.
- Complete frontend projections and reports where the audit finds gaps.
- Run the full exact-SHA validation matrix and remediate genuine failures.
- Create or update a Draft PR targeting `development`; do not merge.

## Migrations added

- None in this workstream session.

## Files changed

- `docs/coordination/progress/assistant-2-progress.md` — initial recovery checkpoint (this commit).

## Half-finished changes

- None at initialization.

## Technical decisions and constraints

- Inventory valuation policy: Perpetual Moving Weighted Average.
- Valuation key: Tenant + Workspace + Warehouse + Product.
- Monetary calculations must use exact decimal arithmetic (database decimal / decimal-safe arithmetic), never binary floating point.
- Preserve four-decimal unit-cost precision where specified by the product policy.
- Unknown legacy costs must remain unvalued until an authorized, reasoned and audited opening valuation is entered. Never infer zero or catalog price.
- Opening valuation must not mutate physical on-hand quantity.
- Actual, approved costs alone may capitalize into WIP; planned duration/rates do not create actual WIP.
- Reuse the established shared operations inventory bridge and shared financial posting / ledger service. Do not create a parallel ledger.
- Posted documents are immutable; corrections use linked reversals and replacement postings.
- Cross-currency aggregation/conversion fails closed until an approved FX source and policy exist. Historical documents retain their original valuation.
- No abnormal-scrap threshold, expense account, variance account, or other accounting policy may be invented.
- All mutations require transactionality, idempotency, audit, tenant/workspace/branch scope, authorization and appropriate MySQL row locks.

## Migrations / files inspection targets

- `database/migrations/2026_12_06_090000_add_inventory_valuation_and_manufacturing_wip_ledger.php`
- `app/Services/Operations/SharedOperationsService.php`
- `app/Services/Manufacturing/ManufacturingService.php`
- `app/Services/Projects/ProjectAccountingService.php`
- `app/Http/Controllers/Manufacturing/ManufacturingController.php`
- `app/Http/Controllers/Projects/ProjectAccountingController.php`
- `app/Models/ManufacturingProductionOrder.php`
- `app/Models/ProjectAccountingValuation.php`
- `docs/product/manufacturing/costing-policy.md`
- `docs/architecture/financial-ledger-contract.md`
- Manufacturing, inventory, ledger and project-accounting Feature / concurrency / frontend-contract tests.
- Relevant PR #64 and the merged workstream's historical commits.

## Blockers and dependencies

- Local WAMP / MySQL 8.4 and browser execution are not accessible from the GitHub connector session. Exact local DB concurrency and browser smoke evidence may therefore require the project owner's local environment unless CI workflows provide equivalent reproducible validation.
- No missing owner-approved abnormal-scrap or FX policy may be replaced with invented business rules; those paths must remain safely blocked pending approval.
- The existing shared posting service and its API must be inspected before any ledger integration changes.

## Test execution and results

- Tests executed in this session: none.
- Results: not yet measured.
- Historical evidence from PR #64 is reference material only and is not a pass claim for this branch HEAD.
- First validation SHA: pending.

## Progress metrics

- Capability completion: 0% of this workstream's capabilities independently verified in this session; inherited implementation coverage is pending audit.
- Test / validation completion: 0% on the assigned branch HEAD.
- Latest validated SHA: none.

## Exact next step

1. Inspect the complete costing policy and ledger contract.
2. Read the entire inventory valuation/WIP migration and all related models/services.
3. Identify existing ledger posting entry points and idempotency keys.
4. Map relevant tests (including tests added after the historical PR's cited SHA) to each policy requirement.
5. Produce a gap matrix in this Progress file before implementing the first feature.
