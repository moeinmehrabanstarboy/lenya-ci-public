# Assistant 2 Progress — Manufacturing, Costing, WIP and Project Accounting

> This file is the durable recovery checkpoint for the `assistant-2-manufacturing-costing` workstream.
> Update it in the same commit as each logical implementation checkpoint.

## Workstream identity

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Dedicated branch: `assistant-2-manufacturing-costing`
- Assigned base commit: `49554381f121d244cc5a21da8985665042eaf0f4`
- Base parent / development SHA at assignment: `77be2108a658aa12c58c828d0fa9e76277bc105c`
- Initial branch HEAD: `49554381f121d244cc5a21da8985665042eaf0f4`
- Latest completed checkpoint: initial recovery plan and static code audit
- Last validated SHA: none yet; no tests have been run on this branch during this work session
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
| 1. Audit policies, existing code, migrations, tests, routes, permissions and old PRs | Complete (static) | Policies, main services, core migrations, current tests, shared ledger APIs, branch and prior PR inspected |
| 2. Inventory valuation | Implemented foundation; validation gaps | Moving average/opening valuation exists; ledger posting and dedicated concurrency/edge tests remain |
| 3. WIP and actual-cost capture | Implemented foundation; reversal gap | Material issue, output allocation and posted direct-cost subledger exist; WIP reversal absent |
| 4. Shared-ledger bridge | Not implemented for stock/WIP | Use PostFinancialJournalEntry and ReverseFinancialTransaction; account mapping policy/configuration is a dependency |
| 5. Production/factory workflows | Broad foundation present | BOM, multilevel explosion, alternatives, work centers, shifts, schedule, reservations, operation logs, outputs and branch gates present |
| 6. Project and contracting accounting | Broad foundation present | Contract revisions, WBS, weighted progress, valuations, partial settlements, advance/retention, guarantees, correction/reversal and private docs present |
| 7. Frontend and reports | Existing pages present; detailed review pending | Manufacturing and projects pages/reports exist; frontend contract and responsive interaction review remains |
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


## Static audit findings — 2026-12-06

### Repository / coordination audit
- The assigned branch head was `49554381f121d244cc5a21da8985665042eaf0f4`; its only parent is `development@77be2108a658aa12c58c828d0fa9e76277bc105c`.
- PR #64 (`assistant-2-manufacturing-project-accounting`) is already merged. The inherited current code contains that implementation; no cherry-pick is needed.
- PR #64's recorded final validation was on an earlier SHA (`93e58357fd96d9b87be5cd1f7a0f9cdf3f3b06fd`), so it does not validate the current assignment branch.
- The current branch has no Actions runs because `.github/workflows/assistant2-validation.yml` only listens to `assistant-2-manufacturing-project-accounting`, not `assistant-2-manufacturing-costing`. Preserve the legacy trigger and add the assigned branch trigger.
- No current-workstream PR exists yet; PR #64 is closed and merged.
- Repository APIs expose no local filesystem working-tree status. A direct Git remote query from this execution environment failed due unavailable DNS/network, so local `git status`, local WAMP/MySQL and browser execution cannot be claimed.

### Capability audit matrix

| Requirement | Existing implementation evidence | Gap / next action |
|---|---|---|
| Moving weighted average | `SharedOperationsService::applyStock` uses Decimal arithmetic under stock-balance row locks; purchase receipts and transfers carry cost snapshots | Add focused zero/unknown-cost, partial/retry and independent-connection MySQL tests; verify rounding boundary and all movement types |
| Legacy opening valuation | Finance-gated, positive existing balance, mandatory reason, workspace currency, zero-quantity movement, audit event; physical quantity is unchanged | No matching GL entry; add audited ledger source linkage after finance chart mapping is explicitly configured |
| Material cost snapshot | `consumeManufacturingStock` snapshots current source average onto immutable inventory movement; WIP debit references material issue | No journal posting to reclassify Inventory to WIP; no safe issue-reversal workflow |
| Finished output | Partial WIP is allocated and a costed finished-goods receipt plus immutable WIP credit is recorded | No journal posting from WIP to inventory; inspect/resolve four-decimal unit-cost × quantity residual so inventory movement total equals WIP credit |
| Labor / overhead / operation | `recordDirectCost` posts a real shared financial expense and adds WIP debit; planned time/rates do not create WIP | Expense remains in operating expense in the general ledger; add explicit, balanced reclassification to WIP when approved account mapping exists; add linked reversal |
| WIP close variance | Finance permission, mandatory reason and Audit exist; closure inserts WIP credit | It does not create a balancing GL journal or select an approved variance account; keep close blocked until mapping exists |
| WIP reversal | WIP entries are append-only and protected by MySQL/SQLite triggers | No reversal relationship/workflow/route/test. Add append-only reversal references and reverse related stock/GL effects atomically |
| Scrap | BOM yield/allowed scrap, material/output scrap quantities and limits exist | Abnormal-scrap accounting intentionally absent; do not invent threshold/account. Keep abnormal path blocked pending approved policy |
| Transfers / returns | Warehouse transfers carry source average; sales returns restore the original sales issue cost | Complete valuation coverage for all transfer legs and returns; ensure the cost movements later connect to shared GL |
| Currency | Workspace functional currency checks reject unsupported cross-currency costing; project accounting uses currency policy | Verify every inventory/WIP source and return path; fail closed where FX is unavailable |
| Production | BOM versions, multi-level BOM, alternatives, work centers, shifts, capacity, schedule revisions, parent/child orders, reservations, operator logs and outputs exist | Broad UI/security regression and additional manufacturing concurrency tests remain |
| Project accounting | Contract revisions, milestone/WBS, weighted progress, daily logs, private documents, guarantees, valuations, partial settlement, advance/retention caps and correction/reversal chains exist | Audit end-to-end correction and partial-payment edge cases on current head; fill only proven gaps |
| Security / tenancy | Current services filter Tenant + Workspace and apply finance / manufacturing / branch authorization; shared stock bridge checks active branch membership | Add isolation regressions for every new ledger bridge and reversal path |
| CI | Existing validation workflow runs SQLite, MySQL 8.4 full suite, migration rollback/reapply, static checks, frontend contracts/build, payment and security checks | Branch trigger excludes current assigned branch; fix before feature commits |

### Shared-ledger contract audit
- Reusable posting API: `App\\Services\\Financial\\PostFinancialJournalEntry::execute(Workspace, User, array)`. It enforces active workspace finance authorization, workspace functional currency, exact debit/credit equality, active chart account and branch/cost-center scope, idempotency hash, append-only journal insertion and audit.
- Reusable reversal API: `App\\Services\\Financial\\ReverseFinancialTransaction::execute(Workspace, LedgerEntry, User, ?reason)`. It writes exactly one linked immutable reversal after validating that the original ledger lines balance.
- The current chart seeds standard accounts including `1200` inventory goods, `1300` other current assets, `3000` equity, `5000` cost of goods sold and `6000` operating expenses. It does not define a dedicated manufacturing WIP account or an approved mapping for opening balance / production variance / abnormal scrap.
- Do not silently assume that `1300`, `3000`, `5000` or `6000` are the approved manufacturing posting accounts. Before GL integration, implement a finance-managed Workspace account mapping (no guessed defaults) or obtain an explicit approved account mapping. Until then, accounting-sensitive completion must fail closed.

### Test coverage currently present (not yet executed in this session)
- `SharedOperationsServiceTest`: controlled opening valuation; perpetual moving average for purchase receipts; internal transfer idempotency and stock constraints; purchase return and sale-return workflows; ledger-linked sales/payment flows; inventory immutability.
- `OperationsConcurrencyTest`: independent-process inventory adjustments, cash/ledger concurrency, manufacturing reservations and operator time-log overlap. It does not currently prove competing moving-average receipts/issues or production WIP/GL posting under concurrency.
- `ManufacturingWorkflowTest`: net BOM consumption ceilings, scrap allowance, WIP close reason/audit, multilevel/child orders, material issue/output, branch access and organization-manager permissions. No WIP reversal or manufacturing journal bridge test exists.
- `ProjectAccountingWorkflowTest`: contract revision caps, weighted WBS progress, ledger-linked valuation, retry-safe partial settlement, correction chains, guarantees, private document delivery and branch/Tenant isolation.
- Existing historical Actions validation on the old PR branch is not treated as a current test result.

### Revised next implementation sequence
1. Add current branch to the dedicated validation workflow (keep the old branch trigger).
2. Add focused accounting-safe shared-ledger mapping setup with mandatory finance approval and no default account assumptions.
3. Add immutable journal references to inventory/WIP source records and a shared manufacturing posting bridge; ensure issue, output, opening valuation and actual conversion costs post balanced journals in the same transaction.
4. Fix and test output allocation rounding so stock receipt value and WIP credit reconcile to the exact same four-decimal amount; preserve any unallocated rounding residual in WIP.
5. Add WIP reversal for supported source types with append-only linkage and atomic inventory / WIP / ledger reversals. Prevent reversals that would make stock negative or invalidate downstream production history.
6. Only implement abnormal-scrap posting once an explicit approved policy threshold and account mapping exists; otherwise keep prohibited excess scrap blocked.
7. Audit the full project-accounting correction/settlement flows and Frontend contract, then run all validation after feature freeze.

## Updated progress metrics — after static audit
- Static repository audit: complete for core policy, shared-ledger contracts, primary services, critical migrations, primary feature tests, current branch and prior PR.
- Core existing implementation: substantial foundations present across inventory, manufacturing, WIP subledger and project accounting; the mandatory manufacturing GL bridge and WIP reversal are still absent.
- Estimated capability completion: 40% (preliminary static estimate; not a test-pass percentage).
- Test / validation completion on current assigned branch: 0%.
- Latest validated SHA: none. Latest source-audit SHA: `5e6ccd115c3ccc6a0c4a49a7e26d5fc274d70c64`.
- CI branch trigger completed; exact validation result recorded below. Next: push and validate the prepared partial-output WIP rounding fix.


## Checkpoint plan — enable CI for the assigned branch

Before changing the validation workflow:
- Target file: `.github/workflows/assistant2-validation.yml`
- Intended change: retain the legacy branch trigger and add `assistant-2-manufacturing-costing`.
- Reason: the assigned branch currently has no workflow runs because this workflow only listens to the prior merged branch name.
- No job commands, services, permissions, secrets, or validation expectations will be weakened or removed.
- Expected evidence: a new push-triggered workflow run attached to the resulting exact branch HEAD.
- Files planned: workflow file and this Progress file only.


## CI branch trigger checkpoint — completed

- Added `assistant-2-manufacturing-costing` to the push branch filters in `.github/workflows/assistant2-validation.yml`.
- Preserved the previous `assistant-2-manufacturing-project-accounting` trigger.
- No job, test command, PHP/Node version, MySQL version, permission, or security audit was removed or weakened.
- Workflow file changed: `.github/workflows/assistant2-validation.yml`.
- Workflow commit: `25df5255e230a273d1e00d7ede9e6c25a3120fea`.
- Branch HEAD verified at the same SHA immediately after the workflow commit.
- Initial run `47696120774` was cancelled when the follow-up Progress commit entered the shared concurrency group; it is not counted as a test failure or a pass.
- Successful complete run for exact HEAD `b411d882eee8f2b1ac618b815e5b69a43822d845`: run `47696145927`, workflow `assistant-2-validation`, conclusion `success`; all four jobs (`quality`, `mysql`, `payment`, `security`) succeeded.
- Validation on `b411d882eee8f2b1ac618b815e5b69a43822d845` passed: SQLite receipt test; SQLite migration rollback/reapply; Wayfinder generation; PHP/ESLint/TypeScript/Oxfmt static checks; frontend contract tests; frontend build; MySQL 8.4 migrations; full MySQL 8.4 Laravel suite; MySQL migration rollback/reapply; payment gateway tests/formatting; Composer and npm security audits.
- This successful run predates the prepared WIP rounding change and is not a pass claim for it.
- Latest validated SHA: `b411d882eee8f2b1ac618b815e5b69a43822d845`; current code-fix validation is pending.
- Capability estimate: 41% preliminary static estimate; validation of the upcoming code-fix SHA is 0% until its new Actions run finishes.
- Next step: publish and validate the prepared rounding reconciliation commit.


## Checkpoint plan — four-decimal partial-output reconciliation

Before implementation:
- Source: `app/Services/Manufacturing/ManufacturingService.php`
- Regression test: `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`
- Behavior: WIP credit must equal the exact four-decimal `total_cost` from the shared inventory receipt, not the pre-rounded proportional target.
- Any rounded output unit cost that becomes zero must fail closed instead of creating positive quantity with zero inventory value.
- Any actual receipt value exceeding the available pre-output WIP balance must fail closed.
- The difference between the proportional target and the actual four-decimal receipt value remains in WIP; the finished-stock value and WIP credit reconcile exactly.
- Regression setup: WIP 10.0000, planned output 7, partial output 3; expected unit cost 1.4286, stock total / WIP credit 4.2858 and remaining WIP 5.7142.
- Files planned: ManufacturingService, ManufacturingWorkflowTest and this Progress file only.


## CI validation for the pre-fix branch head

- Exact SHA: `b411d882eee8f2b1ac618b815e5b69a43822d845`
- GitHub Actions run: `47696145927` — `success`
- Successful jobs: `quality`, `mysql`, `payment`, `security`.
- Quality checks passed: SQLite purchase receipt integrity tests; SQLite migration rollback/reapply; Wayfinder TypeScript generation; static PHP, ESLint, TypeScript and Oxfmt checks; frontend contract tests; frontend build.
- MySQL 8.4 checks passed: all migrations, complete Laravel test suite, rollback/reapply.
- Payment tests and payment formatting passed.
- Security checks passed: Composer dependency audit and npm audit at `--audit-level=high`.
- This result is explicitly limited to the pre-fix SHA above.

## Prepared implementation — partial-output WIP reconciliation

- Implementation commit: `c37b5bb97dff76a25447287c68a823786f92cff3` (parent `b411d882eee8f2b1ac618b815e5b69a43822d845`), included in the fast-forwarded branch head `b7d14982c2090ddcb1fcc62d87066723e745b97d`.
- `ManufacturingService::recordOutput` now validates a non-zero rounded output unit cost, reads the authoritative shared inventory movement cost, rejects missing/mismatched currency or a capitalization amount exceeding WIP, and writes the WIP credit using the actual receipt `total_cost` and unit cost.
- The rounding difference stays in WIP instead of allowing finished-stock value and WIP credit to diverge.
- Added regression test `test_partial_output_keeps_wip_and_finished_stock_values_reconciled_at_four_decimal_places`: input WIP 10.0000, planned quantity 7, output quantity 3; expected stock total and WIP credit 4.2858, residual WIP 5.7142.
- The implementation is now on the branch. Regression and full-suite validation are pending GitHub Actions run `47696593069` on exact HEAD `b7d14982c2090ddcb1fcc62d87066723e745b97d`.

## Progress-only commit CI behavior

- Updated the same validation workflow to ignore pushes that change only `docs/coordination/progress/**`. This prevents a routine durable checkpoint from cancelling a full validation run under the shared `cancel-in-progress` concurrency group.
- The assigned branch and legacy branch push filters remain; `workflow_dispatch` remains. No jobs or assertions are removed.


## Branch checkpoint — partial-output WIP reconciliation published

- Branch: `assistant-2-manufacturing-costing`
- New branch HEAD: `b7d14982c2090ddcb1fcc62d87066723e745b97d`
- This is a verified fast-forward from `b411d882eee8f2b1ac618b815e5b69a43822d845`; no force update.
- Commits in this checkpoint: `c37b5bb97dff76a25447287c68a823786f92cff3` (WIP rounding fix + regression test) and `b7d14982c2090ddcb1fcc62d87066723e745b97d` (CI paths-ignore and durable report).
- Files changed: `app/Services/Manufacturing/ManufacturingService.php`, `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`, `.github/workflows/assistant2-validation.yml`, `docs/coordination/progress/assistant-2-progress.md`.
- No migration was added.
- New GitHub Actions run on the exact new HEAD: `47696593069`, currently `in_progress` at this checkpoint.
- Latest validated SHA remains pre-fix baseline `b411d882eee8f2b1ac618b815e5b69a43822d845` with run `47696145927` success. New HEAD validation is pending.
- Capability completion estimate: 41% (preliminary, static); validation for new HEAD: pending.
- Exact next step: inspect the new Actions run and address real failures, then extend the WIP/ledger workstream.


## Validation result — partial-output WIP reconciliation

- Exact code SHA validated: `b7d14982c2090ddcb1fcc62d87066723e745b97d`.
- GitHub Actions run `47696593069`: `success`.
- All four jobs passed: `quality`, `mysql`, `payment`, `security`.
- The MySQL 8.4 job completed migrations, the full Laravel test suite (including the new manufacturing regression test), and migration rollback/reapply.
- The quality job completed SQLite receipt checks, SQLite migration rollback/reapply, Wayfinder, static PHP/ESLint/TypeScript/Oxfmt, frontend contract tests and production build.
- The payment job completed its migrations, payment gateway tests and formatting.
- The security job completed Composer and npm audits.
- Latest validated implementation SHA: `b7d14982c2090ddcb1fcc62d87066723e745b97d`.
- Current branch head also contains a subsequent Progress-only checkpoint `c1b81bf672b795b96859201434f5c7b4b9143195`; code is unchanged from the validated SHA. Progress-only path filtering prevented a redundant Actions run.
- No migrations added for the WIP rounding fix.

## Newly identified blocker — costing policy cannot be approved

- `manufacturing_costing_policies` has a Workspace-scoped row with `inventory_valuation_method='unselected'` by default, plus `selected_at` and `selected_by`.
- `ManufacturingService::pageData` reads this row and the UI explicitly says costing cannot be finalized until approval.
- No service write method, controller endpoint, route or UI action exists to approve the adopted method. The method is therefore stuck in `unselected` for newly provisioned workspaces.
- Product policy and the assigned workstream both prescribe Perpetual Moving Weighted Average. Do not expose competing methods or permit an unapproved alternate policy.
- Next implementation: provide a finance-authorized, one-time, audited approval action for the only supported value `moving_weighted_average`; require a reason, preserve selected_by/selected_at, and make retries idempotent. Do not fabricate rates or accounting mappings.

## Checkpoint plan — approve the adopted costing policy

Files planned:
- `app/Services/Manufacturing/ManufacturingService.php`
- `app/Http/Controllers/Manufacturing/ManufacturingController.php`
- `routes/manufacturing.php`
- `resources/js/pages/workspaces/manufacturing/index.tsx`
- `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`
- this Progress file

Required behavior:
- Only the existing fixed policy value `moving_weighted_average` is accepted.
- Require Finance Manage authorization and a reason; do not rely on Manufacturing Manage as a substitute for finance authorization.
- Lock the Workspace and policy row; persist `selected_by` and `selected_at`.
- A repeated approval is a no-op with no duplicate audit record; an already selected different value is not overwritten.
- Record an Audit event containing the policy and reason.
- Expose the action only to finance managers; make the page display a clear approved state after success.
- Add feature tests for authorized approval, denial, audit and idempotent retry.
- No migration is expected because the existing policy table already has the needed fields.


## Checkpoint plan — one-time approval of the adopted costing policy

Before implementation (base branch HEAD `08b5a9e6c4d6ced4d236756c6890ecb9f0fbe3a8`):
- Implement a Workspace-scoped, one-time approval for the only adopted policy: `moving_weighted_average`.
- Enforce `FinancialAccountAuthorization::assertCanManage(..., true)`; Manufacturing Manage alone is not sufficient.
- Require a meaningful reason (10–255 characters), lock Workspace and policy row, persist approval actor/time, audit once, and make retries no-ops.
- Do not expose a policy selector or alternate costing method.
- Separate finance-management UI capability from manufacturing-management capability so an authorized finance manager can approve the policy without granting manufacturing write access.
- Add denial, approval, Audit and idempotent retry Feature tests.
- No new migration is expected; the current policy table already contains `selected_at` and `selected_by`.
- Files planned: ManufacturingService, ManufacturingController, routes/manufacturing.php, manufacturing index page, ManufacturingWorkflowTest and this Progress file.


## Costing policy approval implementation checkpoint (prepared)

- Added a one-time approval service for the fixed `moving_weighted_average` value only.
- Approval uses `FinancialAccountAuthorization` and Finance Manage authorization independently of Manufacturing Manage; it locks the Workspace and policy row, persists `selected_by`/`selected_at`, requires a reason, audits approval once, and treats retries as a no-op.
- Existing non-empty policy values are not overwritten. A selected policy with missing approval timestamp fails closed.
- Added throttled route/controller endpoint and Finance Manage-only UI action; the page now distinguishes pending, approved and unsupported policy states.
- Added Feature tests for approval/audit/idempotent retry and denial without Finance Manage.
- No migration added.
- Files changed: `app/Services/Manufacturing/ManufacturingService.php`, `app/Http/Controllers/Manufacturing/ManufacturingController.php`, `routes/manufacturing.php`, `resources/js/pages/workspaces/manufacturing/index.tsx`, `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`, this Progress file.
- Validation is pending until GitHub Actions runs on the resulting exact SHA.


## Policy UI permission refinement

- Preserved the existing `canManageFinance` meaning for direct production-cost forms, so users who lack Manufacturing Manage do not gain controls that the write service would reject.
- Added a separate `canApproveCostingPolicy` projection via `FinancialAccountAuthorization::canManage`; the approval action is now shown only to an authorized finance manager independently of Manufacturing Manage.
- No change to the authorization enforced inside the approval service.


## Checkpoint plan — costing approval audit and CI remediation

Before the next implementation checkpoint:
- Add the missing `manufacturing.costing_policy.approved` event and approved metadata keys to the central Audit allowlist. This is required because the policy approval service already emits that event.
- Keep the existing Finance-only approval capability separate from Manufacturing Manage; preserve `canManageFinance` for direct production-cost forms.
- Add a Feature test proving a Workspace manager with Finance Manage but without Manufacturing Manage can view and approve the adopted costing policy.
- Reject inconsistent legacy policy rows that say `unselected` while already containing approval metadata; do not overwrite those values.
- Require the owning business Organization to remain active during approval.
- Extend the existing Oxfmt automation to this dedicated branch only; use a branch-specific concurrency group and preserve the legacy branch trigger.
- Validate the resulting exact code SHA with the existing validation workflow; do not reduce tests or alter unrelated job commands.
- Planned files: `app/Services/Audit/RecordAuditEvent.php`, `app/Services/Manufacturing/ManufacturingService.php`, `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`, `.github/workflows/assistant2-frontend-format.yml`, and this Progress file.
- No migration is planned.
- Current evidence before implementation: branch HEAD `368cee5e137b13364d2ffaf9dfbd36aafbfa0268`; validation run `47697473798` has security and payment passed, quality failed only its changed-frontend Oxfmt check, and MySQL full suite is pending.


## Implementation checkpoint — costing approval audit and validation remediation

- Added `manufacturing.costing_policy.approved` to the central Audit subject and metadata allowlists. The pre-fix approval service already emitted this event; without the allowlist entry, first-time approval would throw and roll back.
- Tightened policy approval: an `unselected` row carrying `selected_at` or `selected_by` is now treated as inconsistent and fails closed rather than being overwritten.
- Added an active-Organization check within the same Workspace-locked transaction before approval.
- Added Feature coverage proving a Workspace `manager` with `finance.manage` but without `manufacturing.manage` can see and approve the costing policy; the UI approval flag remains separate from direct-cost write capability.
- Added a regression test for an inconsistent pending policy row and no Audit side effect.
- Extended `.github/workflows/assistant2-frontend-format.yml` to include only the assigned branch in addition to its existing legacy branch, added a self-trigger for formatter workflow changes, and isolated formatter concurrency per Git ref. The formatter continues to commit only to the triggering branch and does not change validation commands.
- No migration added.
- Files changed in this checkpoint: `app/Services/Audit/RecordAuditEvent.php`, `app/Services/Manufacturing/ManufacturingService.php`, `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`, `.github/workflows/assistant2-frontend-format.yml`, this Progress file.
- The UI formatting issue reported by Actions run `47697473798` will be handled by the branch-scoped Oxfmt workflow; frontend contract/build checks were skipped by that earlier quality failure and must pass on the final SHA.
- Exact pre-remediation head: `256a266c85220ad047b81f3fc19e9390c8276220`. New implementation validation is pending.
- No local PHP, MySQL or browser execution is claimed; CI remains the source of validation evidence for these commits.
- Next: verify formatter and all validation jobs on the exact new SHA; investigate and fix genuine test/runtime failures.


## Validation checkpoint — formatting and exact-SHA rerun

- GitHub Actions run `47697852817` checked out `7d164cc8a2a0335040b09f4d1688343ee92c87bd`.
- Its quality job passed SQLite purchase-receipt checks and SQLite migration rollback/reapply, then Pint reported exactly one class-spacing issue: an extra blank line before the new Finance Manager Feature test. The changed-frontend Oxfmt failure from the previous run was addressed by the formatter workflow.
- Formatter workflow run `47697852768` completed successfully and created formatting commit `33ec6d311c47ed02a6d116e22401b9f5b77820ce` on this branch only.
- Removed the one reported extra blank line from `ManufacturingWorkflowTest.php`; this is a formatting-only correction to the same test addition, not a test relaxation.
- The MySQL run for the earlier pre-audit-fix SHA `368cee5e137b13364d2ffaf9dfbd36aafbfa0268` failed with the reproduced `Unsupported audit event` exception in `RecordAuditEvent::execute`; both Audit allowlist entries have since been added.
- The current exact-SHA validation must re-run the full quality, MySQL, payment, and security jobs after this formatting correction. No final pass is claimed yet.
- Current implementation scope in this checkpoint: policy audit whitelist, finance-only approval permission separation, active Organization validation, inconsistent-policy fail-closed guard, and regression tests.


## Checkpoint plan — complete Audit subject workspace validation

- Exact code SHA tested: `5ab463d8602da809eb3b4d86e38465f649104f76` (Actions run `47698007803`).
- Results: quality passed; payment passed; security passed; MySQL 8.4 migrations passed, but the full suite failed with 658 passed, 3 failed, 1 skipped.
- Two Manufacturing failures share one cause: the new event key and subject type are allowlisted, but `RecordAuditEvent::execute` still has no tenant + workspace scoped subject-existence case for `manufacturing_costing_policy`.
- Next edit: add the explicit scoped existence query against `manufacturing_costing_policies` to the central Audit subject validator, keeping the Tenant and Workspace predicates mandatory; add/retain approval regression coverage.
- The third failure is `Financial/ChequeManagementTest::aging report group`, where the expected `-9` calendar-day offset was returned as `-10`. This is outside the assigned manufacturing/project-accounting scope; do not modify cheque/payroll/other workstream code.
- Planned files: `app/Services/Audit/RecordAuditEvent.php`, `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`, and this Progress file.
- No migration is planned. The frontend formatter, PHP Pint, static checks, TypeScript, frontend contracts, build, payment tests and security audit passed on the preceding tested SHA.


## Audit subject scope fix

- Added the missing `manufacturing_costing_policy` subject-existence branch to `RecordAuditEvent::execute`.
- The validator now confirms the exact policy row exists under the supplied Tenant **and** Workspace before accepting the event; a policy ID from another scope is rejected.
- This completes the three required Audit allowlist layers for the event: event key → subject type → scoped subject existence, while metadata remains limited to the approved method, reason and role.
- No migration added.
- No unrelated cheque, payroll, subscription, or shared operations code changed.
- Exact pre-fix checkpoint: `07e010a250fbb34ee2fd5ba3d79e7917b1d54bc7`; validation after this fix is pending.


## Validation checkpoint — MySQL Audit scope regression fixed

- Exact tested code SHA: `5b844eba2335eca25d46908f2ed53c46e34e8e8e`.
- GitHub Actions validation run: `47698407742`.
- Quality: **passed** — PHP/Pint, ESLint, TypeScript, Oxfmt, frontend contract tests, production build, SQLite receipt integrity and SQLite migration rollback/reapply.
- Payment: **passed** — MySQL migrations, payment gateway tests and formatting.
- Security: **passed** — Composer and npm dependency audits.
- MySQL 8.4: migrations **passed**; full Laravel suite **660 passed, 1 failed, 1 skipped (4,984 assertions)**.
- Both manufacturing costing-policy approval tests that failed on the previous SHA now pass. The Audit event is validated against the exact policy row using both Tenant and Workspace IDs. No duplicate policy or ledger was created.
- The one remaining failure is outside this workstream: `Tests\\Feature\\Financial\\ChequeManagementTest::aging report group`; expected `weightedDayOffset=-9`, actual `-10`. It originates in the cheque-aging calculation/test and must be routed to the owning finance/cheque workstream; this branch does not change it.
- Since the MySQL full suite exits non-zero, the subsequent MySQL migration rollback/reapply step is skipped by the existing workflow. SQLite rollback/reapply did pass.
- Project Accounting audit: service and existing Feature suite already cover contract revisions, retained/advance caps, guarantee issue/release, weighted WBS, progress report corrections, private document integrity/branch authorization, shared-ledger valuations and retry-safe partial settlement. No duplicate project workflow was introduced.
- Remaining major implementation gates: WIP-to-general-ledger posting (currently WIP is an immutable subledger; no verified mapping for a dedicated WIP asset / variance account exists in the shared chart); material issue / output / direct-cost WIP reversal; approved FX conversion (currently fail-closed); abnormal scrap accounting policy; independent MySQL concurrency coverage; remaining UI/report gaps.
- No migration added in this checkpoint.
- No changes to `development`, `main`, other assistant branches, payroll, subscription or cheque code.
- Latest validated SHA: `5b844eba2335eca25d46908f2ed53c46e34e8e8e` (with the stated unrelated cheque test failure).
- Exact next step: review shared financial account/chart and operations integrations for a supported, finance-configurable account mapping before any GL posting. Do not select or invent a WIP/variance account code; if the chart exposes no approved account, record it as a financial configuration blocker.


## Exact-SHA validation result — Audit subject scope fix

- Code SHA checked: `5b844eba2335eca25d46908f2ed53c46e34e8e8e`.
- GitHub Actions run: `47698407742`, workflow `assistant-2-validation`.
- All workflow jobs completed; 3/4 jobs passed:
  - `quality`: success — SQLite purchase-receipt checks, SQLite migration rollback/reapply, Wayfinder, PHP/Pint, ESLint, TypeScript, Oxfmt, frontend contract tests and frontend build.
  - `payment`: success — database migrations, payment gateway tests and formatting.
  - `security`: success — Composer and npm dependency audits.
  - `mysql`: migration step succeeded; full Laravel suite reported **660 passed, 1 failed, 1 skipped (4,984 assertions)**.
- The only remaining MySQL suite failure is outside Assistant 2 scope: `Tests\\Feature\\Financial\\ChequeManagementTest::test_aging_report_groups_open_cheques_by_direction_currency_and_due_bucket`, expected `weightedDayOffset=-9`, actual `-10`. The test constructs due dates using application-default UTC `now()`, while the service correctly evaluates the report's `asOf` date in the Organization timezone. During this run the Organization timezone had already crossed midnight; the test does not freeze time. This is a time-dependent test fixture, not a Manufacturing or Project Accounting failure.
- The four manufacturing costing policy approval tests passed in this run; the earlier Audit subject-scope exception is fixed.
- Because the MySQL full-suite step failed, the subsequent MySQL rollback/reapply step was skipped. It must be re-run after the cheque fixture is made deterministic by its owning workstream; do not alter cheque files from Assistant 2.
- Latest exact-SHA validation evidence: `5b844eba2335eca25d46908f2ed53c46e34e8e8e`; overall CI is not fully green.
- No tests were removed, weakened or skipped by this workstream. No migrations added for the approval/Audit fix.
- Current test evidence: 3/4 CI jobs green; 660/661 executed MySQL tests passed; 1 unrelated time-dependent cheque test failed; 1 skipped by existing test conditions.
- Preliminary capability completion remains 43%; validation execution is approximately 90% of the available CI matrix, but full green validation is blocked by the cross-workstream cheque test and its skipped post-suite rollback step.
- Next: (1) continue WIP/ledger reversal design using only the shared journal service; (2) design an explicit finance-managed chart-account mapping without defaults; (3) do not post production journal entries until both account mapping and authorized actor flow are safely defined; (4) complete the branch-specific exact-SHA validation after the unrelated cheque fixture becomes deterministic.

## Cross-workstream blocker handoff

- Owning area: Financial Cheque Management / Assistant 1.
- Suggested isolated test correction: freeze Carbon at a safe midday timestamp in the existing aging report fixture (with a try/finally reset), or derive fixture due dates from the same Organization timezone's frozen `asOf` date. Preserve the existing expected calendar-day semantics; do not relax the assertion.
- Assistant 2 did not change cheque service, cheque route, cheque test, payroll, tax or subscription code.


## Planned implementation checkpoint — pre-output WIP source reversal

Before writing code for this bounded WIP reversal:
- Scope is intentionally limited to reversing a debit WIP source before any production output is posted. Once finished/semi-finished output has been recorded, reject source reversal; do not recalculate already-capitalized source costs implicitly.
- Eligible source rows: `material_issue` and `direct_cost` WIP debits only. Reversal is a new immutable WIP credit referencing the original WIP row; never update/delete the original WIP record.
- Material issue reversal must restore the exact original product/warehouse/quantity at the issue's original unit-cost and currency snapshot through an explicit shared `SharedOperationsService` reversal movement, never by falsely classifying it as production output or an ordinary opening valuation.
- Persist the per-issue scrap quantity snapshot. On material reversal, decrement the order-material aggregate consumed/scrap totals with row locks; return inventory as available stock (reservation must be explicitly re-created by the normal reserve flow).
- Direct-cost WIP reversal removes only that WIP allocation; the original financial expense/payment ledger entry remains unchanged because no approved WIP GL capitalization map exists yet. Do not reverse actual cash/payment facts.
- Require Finance Manage + Manufacturing Manage + Tenant/Workspace membership + branch authorization, reason, idempotency key and same-transaction Audit/order-event records.
- Lock order, source WIP row, source material/cost row, and stock balance in a deterministic order. Require same organization currency; reject if WIP balance cannot fully cover reversal.
- Require order status `in_progress` or `paused`, no output rows, and no existing reversal. Retry with same payload returns the original reversal; changed payload under same key is rejected.
- Output reversal and general-ledger reversal remain explicitly unavailable until WIP GL account mapping and output stock reversal policy are resolved. No unapproved journal entries will be generated.
- Planned files: `app/Services/Operations/SharedOperationsService.php`, `app/Services/Manufacturing/ManufacturingService.php`, `app/Http/Controllers/Manufacturing/ManufacturingController.php`, `routes/manufacturing.php`, `app/Services/Audit/RecordAuditEvent.php`, manufacturing stock/WIP migration(s), `resources/js/pages/workspaces/manufacturing/order.tsx`, relevant Feature tests, and this Progress file.
- First validation gate: Oxfmt/Pint/TypeScript/frontend build/SQLite; second gate: full MySQL 8.4 suite. The known cheque-aging date fixture remains outside this branch's ownership.


## Checkpoint plan — finance-managed manufacturing chart-account mappings

Base branch HEAD: `fe207422ab5c9977b0589a1c09fa03f748e8e3d6`

- Add a dedicated append-only, Workspace-scoped, revisioned mapping history for only `inventory_asset` and `work_in_progress_asset`.
- Require Finance Manage authorization and a non-empty reason for each mapping revision.
- Require explicit selection of an active `financial_chart_accounts` row belonging to the exact Tenant + Workspace; both mapped accounts must have `account_type=asset`.
- No default chart account, no hardcoded account code, no opening-offset / variance / abnormal-scrap mapping.
- Preserve all historical mappings; determine the current mapping by the highest revision for each role. Add DB triggers preventing update/delete.
- Use only Decimal-safe identifiers and existing tenant/workspace-scoped foreign keys and Workspace row locks.
- Project current mappings + active asset chart accounts only to Finance Manage users; add a reasoned UI to create a new revision without deleting/replacing history.
- Add feature tests for authorization, explicit chart account ownership/type, revision history, audit, retry/conflict handling and UI contract.
- No automatic GL posting is enabled by this feature; it only captures approved account mapping. Do not expose a production-posting action until the source-bound bridge is designed and tested.
- Planned files: a new migration; new mapping model/service or methods inside ManufacturingService (prefer dedicated service); ManufacturingController; routes/manufacturing.php; manufacturing index TSX; ManufacturingWorkflowTest; RecordAuditEvent allowlists; Progress.
- Exact next step: add the migration with composite Tenant/Workspace/chart-account FKs, role+revision unique key and MySQL/SQLite immutability triggers; then implement the Finance-authorized revision action.


## Migration checkpoint — immutable manufacturing account-mapping history

- Added `database/migrations/2026_12_06_110000_create_manufacturing_ledger_account_mappings.php` to create Workspace/Tenant-scoped account-mapping history.
- Mapping roles are data values only; the service will accept only `inventory_asset` and `work_in_progress_asset`.
- Composite foreign keys enforce exact Workspace and Chart Account ownership.
- Unique keys enforce one revision number per role and one idempotency key per Workspace.
- MySQL and SQLite triggers reject every update/delete; a changed mapping is a new revision.
- No account ID/code is seeded, no opening-offset / variance / scrap mapping is created, and no GL posting is enabled by this schema.
- Migration rollback removes only its own triggers and table.
- Migration test execution is pending GitHub Actions on the resulting branch SHA.


## Service implementation checkpoint — Finance-managed chart-account mapping revisions

- Current verified branch HEAD before service implementation: `37280104e9512444311fbf5bee177211cfde5607`. The new immutable table migration from the preceding checkpoint is retained; no duplicate migration will be created.
- Next logical changes: add a dedicated `ManufacturingLedgerAccountMappingService` for Finance Manage authorization, append-only revision creation, explicit active asset chart-account validation, reason, idempotency, same-Workspace locking and shared Audit; expose current/history rows and active asset choices only to Finance Manage users.
- Integrate the read model into manufacturing page data, add a rate-limited route/controller action and the Audit event/subject existence registration.
- Add Feature tests for two distinct mapping roles, explicit asset choice, tenant/workspace isolation, authorization denial, idempotent retry, revision history, audit and DB immutability.
- UI will show the existing revision history and require a human selection; never preselect an account or imply any GL posting has been enabled.
- Planned files: `app/Services/Manufacturing/ManufacturingLedgerAccountMappingService.php`, `app/Services/Manufacturing/ManufacturingService.php`, `app/Http/Controllers/Manufacturing/ManufacturingController.php`, `routes/manufacturing.php`, `app/Services/Audit/RecordAuditEvent.php`, `resources/js/pages/workspaces/manufacturing/index.tsx`, `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`, and this Progress file.
- GL posting remains disabled. This feature records approved account roles only; no journal entry is posted.
- No change planned to shared ledger behavior, cheque, payroll, subscription, `development`, `main` or other assistant branches.


## Implementation checkpoint — finance-managed account mapping service

- Added `ManufacturingLedgerAccountMappingService` for exactly two mapping roles: `inventory_asset` and `work_in_progress_asset`.
- Account selection is explicit. The selected chart account must be active, `account_type=asset`, and owned by the exact Tenant + Workspace. The two current mapping roles cannot point to the same chart account.
- Writes lock the Workspace row, require Finance Manage and writable business-workspace entitlement, require an active Organization, and append the next revision. No prior mapping row is updated or deleted.
- Idempotency uses a Workspace-scoped key and payload hash; exact retries return the existing mapping ID and changed payloads are rejected.
- Audit event `manufacturing.ledger_account_mapping.created` now records the role, chart account, revision and reason. Audit subject existence checks both Tenant and Workspace.
- Manufacturing page data exposes mapping history and active asset choices only to Finance Manage users.
- Added a rate-limited `POST /ledger-account-mappings` controller/route. The response explicitly states that a mapping record does not post a journal entry.
- Added feature tests for two mapping roles, separate asset accounts, revision replacement/history, audit count, exact retry, finance authorization, invalid expense account, cross-workspace account rejection, and DB update/delete immutability.
- No new migration in this checkpoint; the previously committed `2026_12_06_110000_create_manufacturing_ledger_account_mappings.php` schema is reused unchanged.
- Frontend mapping UI is now implemented in `resources/js/pages/workspaces/manufacturing/index.tsx`: Finance Manage-only versioned mapping form, no-default account selector, current/previous revision history, reasons, timestamps, status badge, and an explicit note that mappings do not post GL. The formatter run `47699942162` succeeded and created style commit `51ff0b800878ba3bf3ca377ea393199e87c36c0d`.
- No automatic GL posting is enabled; no WIP account code or offset account was invented.
- Exact implementation parent: `a06525df39f233a3c71324b9f54c8801ebcbd813`.
- Next: add the reasoned frontend form/history display, then run branch-scoped formatter and the complete validation workflow.


## Frontend mapping UI checkpoint

- UI feature commit: `99653aec2daf820c1dfc5a799feaeb5bf4d25b22`.
- Frontend formatter commit: `51ff0b800878ba3bf3ca377ea393199e87c36c0d` (parent `99653aec2daf820c1dfc5a799feaeb5bf4d25b22`).
- Formatter workflow `47699942162`: success; Oxfmt applied to the changed manufacturing page and committed only to this assistant branch.
- UI behavior: Finance Manage-only card; role choice limited to inventory asset/WIP asset; account SelectField has a blank “انتخاب کنید” option; reason mandatory (10–255 chars); idempotency key rotates after successful save; current and historical revisions show account, revision, date, reason, and current badge.
- The UI states clearly that account mapping does not issue GL journals.
- Exact validation workflow `47699942142` is running on pre-format SHA `99653aec2daf820c1dfc5a799feaeb5bf4d25b22`. Its Quality job failed solely because that pre-format page was not Oxfmt-clean; formatter commit is later than the run. Security succeeded; MySQL suite and Payment job were still running at this checkpoint.
- A full exact-SHA validation is required on current formatted code SHA `51ff0b800878ba3bf3ca377ea393199e87c36c0d`; GitHub App formatter pushes do not automatically start a new workflow, so trigger it with the next meaningful code/test checkpoint rather than claiming the stale run validates the formatted SHA.
- Next: improve the account selector so already-currently-mapped accounts are excluded, then run all validation on the resulting formatted head.


## Implementation checkpoint — restrict production posting account eligibility

- Tightened both the Finance-only account selector and server-side mapping validator to accept only active, debit-normal asset leaf accounts that are not linked to cash/bank accounts or financial categories.
- This prevents a cash/bank control account or a parent account from being selected as the inventory/WIP control account merely because its broad type is `asset`.
- Added Feature coverage creating a real financial cash account through the shared `CreateFinancialAccount` service and verifying its linked chart account cannot be mapped as inventory/WIP.
- Existing explicit account selection, immutable revisions, reason, Finance Manage authorization, Workspace lock, idempotency and Audit semantics are unchanged.
- No migration, account code, default mapping, financial journal or ledger-side behavior changed.
- CI/tests remain intentionally deferred until the end of the development phase, per owner instruction.


## Follow-up — exact test fixture correction and account selector UX

- The latest MySQL run on the account-mapping UI SHA reported 662 passed, 2 failed and 1 skipped. The mapping failure was isolated to the cross-Workspace test fixture: it discarded the owner returned by the second `business()` fixture and incorrectly called `ChartOfAccounts::ensure` using the first Workspace's owner. The financial authorization rejection was correct; the fixture now uses the second Workspace's own owner and then restores the original Tenant before testing rejection of the foreign account.
- The other MySQL failure remains the pre-existing time-dependent Cheque aging test owned by Assistant 1; Assistant 2 has not modified its service or test.
- Improved the UI account picker so accounts already used by the current Inventory or WIP mapping are excluded from the available options. Changing mapping role clears the prior account selection; when no unused eligible asset account exists, the page asks Finance to define a separate asset account instead of presenting unusable options.
- No backend authorization was relaxed; immutable history, active asset leaf eligibility, Tenant/Workspace scope, Finance Manage and Audit remain enforced.
- Exact base for the prepared follow-up code: `ab1c7732a410861b29e399a97b2f29e36cfddd67`.
- Files changed: `resources/js/pages/workspaces/manufacturing/index.tsx`, `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php`, this Progress file.
- Run `47700267326` is the current validation run on the base SHA; do not move the branch ref until it completes so the run is not cancelled.


## Exact test/style follow-up details

- Validation run `47700267326` on SHA `ab1c7732a410861b29e399a97b2f29e36cfddd67` completed with 662 passed, 2 failed, 1 skipped (5,005 assertions).
- MySQL failures: (1) the known cross-workstream Cheque aging fixture midnight drift (`-10` vs `-9`); (2) mapping cross-Workspace test used the first Workspace's owner when initializing the second Workspace's chart. The latter is corrected in prepared commit `38ca5bd766218085f55154b34d9fcf1efb2a1584`.
- Quality failure was Pint formatting only: one extra blank line between Feature methods. Removed in the follow-up commit; no assertion or test was changed/removed.
- The account selector follow-up in `38ca5bd766218085f55154b34d9fcf1efb2a1584` excludes every account already used by a current mapping, clears selected account when role changes, and provides a useful empty state.
- Next: publish the prepared commits fast-forward only; let Oxfmt validate the modified TSX; run the full workflow on the final formatted SHA. Cross-workstream cheque remains the only known unrelated suite failure.


## Pint correction checkpoint — current branch validation

- Current formatted branch HEAD at preparation: `b090549f1e05965d00872e4a362278a5198bc4f0`.
- Validation workflow `47700708351` runs on code SHA `2cd115fca3ef72c7bf88de8c89f6cfe3abd01c89`; Security and Payment succeeded, Quality failed in Pint's changed-PHP style check, and MySQL 8.4 full suite is still executing.
- Exact Pint diagnostic: `ManufacturingWorkflowTest.php` must import `Illuminate\\Database\\QueryException` and use the short class name in both catch clauses. Prepared correction adds that import and changes only the two catch clauses; no test assertion or behavior changes.
- The frontend Oxfmt workflow `47700708350` passed. Current branch HEAD is the Oxfmt result `b090549f1e05965d00872e4a362278a5198bc4f0`; page is formatted.
- Confirmed UI's `is_current` contract is numeric: mapping service SQL returns `CASE ... THEN 1 ELSE 0 END AS is_current`, and TS type is `number`; filter `mapping.is_current === 1` is correct.
- Regression fixture now uses the second Workspace owner when initializing its own chart of accounts; foreign-account check restores the first Tenant. This correction is present in `38ca5bd766218085f55154b34d9fcf1efb2a1584` and descendants.
- Prepared style fix is based on current HEAD `b090549f1e05965d00872e4a362278a5198bc4f0`; not yet published while MySQL run `47700708351` remains in progress.


## Pint fix published / new validation started

- Pint correction is published in Commit `1cb4755c4a04d25bc0e40b043bb538d98f05b92f` (parent `b090549f1e05965d00872e4a362278a5198bc4f0`).
- The correction adds `Illuminate\\Database\\QueryException` to imports and uses the short class name in both catches. No test behavior/assertion changed.
- Previous validation `47700708351`, exact SHA `2cd115fca3ef72c7bf88de8c89f6cfe3abd01c89`: Security and Payment succeeded; Quality failed only the Pint import style check; MySQL 8.4 reported 663 passed, 1 failed, 1 skipped (the only failing test was the unrelated Cheque date-boundary test).
- The two mapping tests, all WMA approval tests, and all manufacturing tests passed in that MySQL run; the earlier incorrect second-Workspace owner fixture is fixed.
- New complete validation run `47701175290` is running against exact code SHA `1cb4755c4a04d25bc0e40b043bb538d98f05b92f`; Security has succeeded, while Quality build, MySQL suite and Payment are still running.
- Current code SHA under validation: `1cb4755c4a04d25bc0e40b043bb538d98f05b92f`.
- Branch Progress update itself uses only `docs/coordination/progress/**`, which is ignored by the validation workflow; it does not change application code or the tested source tree.


## Planned implementation checkpoint — inventory cost journals for sales and partial returns

Current branch HEAD before this plan: `ea677fdfcf6dcf38487abbaf859bb0c0e183d3fc`.

### Goal
Align perpetual moving weighted-average stock movements with the existing shared general ledger without creating a second ledger or changing historic posted entries.

### Planned behaviour
- Supplier payable posting uses the latest Finance-approved `inventory_asset` mapping when one exists; the existing system chart inventory account `1200` remains the compatibility path only while the Workspace has not configured a manufacturing inventory mapping.
- Sale finalization reads the exact `sale` inventory movement cost snapshots created in the same outer transaction. For tracked-stock lines, it posts a balanced COGS debit / Inventory credit using the same weighted-average total and organization base currency. An unpriced or foreign-currency movement must not create a zero or guessed cost entry.
- Add a Finance-managed optional `cost_of_goods_sold_expense` mapping role to choose the COGS debit account. When not configured, use the existing system COGS chart account `5000`; do not create an arbitrary account.
- Add an immutable source-to-journal link table for sale cost journals and sale-return cost journals. Each source record snapshots the exact historic inventory and COGS chart-account IDs, journal entry ID, cost amount, currency, actor, and idempotency data. It is not a second ledger: all entries remain in the official `ledger_entries` / `ledger_lines`.
- Partial sale returns compute cost from the original weighted-average cost snapshot used by the shared inventory restore. If the original sale has a cost-journal link, post a proportional Inventory debit / COGS credit against the exact accounts in that original link. If the sale predates this integration and has no link, do not fabricate a COGS reversal.
- Any return that requires a financial cost journal requires Finance Manage. Its stock restoration, cost journal and link row stay within the same surrounding transaction; failure rolls back the stock return.
- Purchase payable and sale cost mapping IDs are resolved under the exact Tenant + Workspace. Revisions for past sales remain discoverable through immutable source links; returns never use the current mapping in place of historical accounts.

### Planned files
- New migration: `database/migrations/2026_12_06_120000_create_operations_inventory_cost_journal_links.php` (composite Tenant/Workspace FKs, official Ledger FK, chart-account snapshot FKs, unique source and idempotency keys, MySQL/SQLite immutability triggers).
- `app/Services/Financial/FinancialDocumentService.php` (mapped inventory account, sale COGS journal, partial return COGS reversal, purchase payable mapped account).
- `app/Services/Operations/SharedOperationsService.php` (pass exact return movement cost snapshot into shared financial reversal).
- `app/Services/Manufacturing/ManufacturingLedgerAccountMappingService.php`, `app/Http/Controllers/Manufacturing/ManufacturingController.php`, `routes/manufacturing.php`, `resources/js/pages/workspaces/manufacturing/index.tsx` (third optional COGS expense mapping role).
- `app/Services/Audit/RecordAuditEvent.php` (Audit subject/event allowlists, tenant/workspace subject check).
- `tests/Feature/Operations/SharedOperationsServiceTest.php`, `tests/Feature/Manufacturing/ManufacturingWorkflowTest.php` (priced stock fixtures, ledger line/account snapshot and partial return assertions).
- This Progress file.

### Constraints
- No CI/PHPUnit/Build/security workflow until feature freeze/final validation, per owner instruction.
- No changes to `development`, `main`, other assistant branches, payroll, subscription, tax or cheques.
- Never alter existing journal rows; new sale-return journal is a new compensating entry.
- Decimal only; no Float; no zero-valued cost when valuation is missing.
- If source cost/currency snapshot or original posting account references are missing, fail closed or leave a clearly legacy/unposted source without inventing a value.

### Exact next step
Implement the migration and Finance-approved COGS mapping role; then adapt payable/sale/partial-return journal flows and add focused Feature coverage. Commit each logical slice and update this file before the next slice.


## Migration checkpoint — immutable sales inventory-cost journal links

- Added `database/migrations/2026_12_06_120000_create_operations_inventory_cost_journal_links.php`.
- The new table is a source-link and historical-account snapshot only; it is **not** a parallel ledger. It references the official shared `ledger_entries` row and both chart-account IDs for the original sale / partial-return cost journal.
- Explicit Tenant + Workspace composite FKs cover the sale order, optional sale return, official journal entry, inventory chart account and COGS chart account.
- Unique source and idempotency keys prevent a sale or sale-return source from acquiring duplicate cost journals.
- MySQL and SQLite triggers reject all UPDATE/DELETE. The rows retain the exact account IDs, amount, currency and journal entry used at posting time so later mapping changes cannot redirect an old return.
- No account is seeded and no GL entry is written by the migration.
- No existing schema or journal history is altered.
- Migration execution is intentionally deferred with all CI/tests until feature freeze, per owner instruction.
- Files changed: only the new migration and this Progress file.
- Exact migration parent: `532e4f240010c4a0df584fa33b2be1101451b20c`.
- Next: add the optional Finance-managed `cost_of_goods_sold_expense` mapping role and its filtered UI/account validation, then wire mapped inventory + COGS accounts into purchase posting, sale COGS and partial sale-return reversal.


## Implementation checkpoint — Finance-managed COGS chart mapping role

- Extended the append-only Workspace mapping service with an optional `cost_of_goods_sold_expense` role alongside inventory asset and WIP asset.
- COGS selection is limited server-side and in the Finance-only selector to active, debit-normal, unlinked, uncategorized expense leaf accounts in the exact Tenant + Workspace. Asset/expense account types cannot be interchanged.
- The UI now selects an expense leaf account for COGS and an asset leaf account for inventory/WIP; it still excludes accounts already used by any current mapping and requires a reason. No automatic account choice is made.
- The existing account role revision schema and Audit allowlist already support role labels as values, so no additional migration or broad Audit event was needed.
- Expanded the mapping Feature coverage for the existing system COGS account `5000`, role-specific chart type rejection, Finance page data, and Audit row count.
- Files changed: `ManufacturingLedgerAccountMappingService.php`, `ManufacturingController.php`, `resources/js/pages/workspaces/manufacturing/index.tsx`, `ManufacturingWorkflowTest.php`, this Progress file.
- Tests/CI remain deferred until feature freeze as instructed. No local execution is claimed.
- Exact implementation parent: `96885e611150bb45acbcbb04b746df25880df488`.
- Next: use current Finance-approved inventory and COGS mappings (with system code fallbacks only when no mapping exists) to post purchase inventory / sale COGS through the existing shared journal writer, and record immutable historical source links for partial return cost reversals.


## Planned implementation checkpoint — shared FinancialDocumentService stock-cost journals

Base HEAD for this implementation: `e26bebc11dd5a2d56a6c97c4ecadb621c5b24ebb`.

- Add a small resolver inside `FinancialDocumentService` for current Finance-approved `inventory_asset` and `cost_of_goods_sold_expense` mappings. If no mapping exists, preserve the existing system chart defaults `1200` (inventory) and `5000` (COGS) instead of introducing a new code. If a mapping exists but its chart account is no longer active/valid, fail closed; do not silently fall back.
- On `postPayable`, debit the resolved inventory control account rather than hard-coding `1200`.
- On `recordSale`, query every tracked sale line's exact stock movement snapshot (`sale` / `sale_order` / order ID). Require a complete one-to-one set, positive `total_cost`, valuation currency equal to organization base currency, and exact representability at organization currency precision. Post a separate balanced COGS journal (Debit COGS / Credit Inventory) using the existing shared `PostFinancialJournalEntry`; keep the original revenue/AR journal amount and idempotency unchanged.
- Create one immutable `sale_cogs` source link row for each sale COGS journal, storing the exact inventory and COGS chart-account IDs, amount, currency and official journal ID. This is the historical account snapshot needed for partial sale returns.
- In `returnSale`, calculate the return cost only from the restored stock movements' original WAC snapshot. If the original sale has a `sale_cogs` link, post a separate partial reversal (Debit Inventory / Credit COGS) against those historic account IDs, bounded by the not-yet-returned original sale cost. If the original sale predates this integration and has no link, do not invent a reversal.
- Any return requiring COGS correction needs Finance Manage, and the stock restoration + new shared GL journal + immutable link stay in the same outer transaction.
- If the sale has unpriced legacy stock, its movement cost is missing, or the cost currency cannot be represented in base ledger precision, reject finalization with a validation error; do not post a zero or guessed cost.
- Planned files: `app/Services/Financial/FinancialDocumentService.php`, `app/Services/Operations/SharedOperationsService.php`, `tests/Feature/Operations/SharedOperationsServiceTest.php`, this Progress file.
- No CI/PHPUnit/Build/security workflow until feature freeze/final validation, per owner instruction. No development/main/other assistant branch changes.


## Implementation checkpoint — shared purchases and sale COGS journal

- Added shared account resolvers in `FinancialDocumentService`: Finance-approved current inventory/COGS mappings are used when configured; existing official system chart codes `1200` (inventory) and `5000` (COGS) remain compatibility defaults only when the corresponding mapping has never been configured. An existing mapping whose account is deactivated, re-parented or changed to an incompatible type fails closed instead of silently falling back.
- Supplier payable posting now uses the approved inventory account mapping for its inventory debit.
- Sale finalization now checks the exact set of stock-issue movements for all tracked sale lines. It rejects missing rows, missing/non-positive WAC snapshots, non-base valuation currency and costs that cannot be represented exactly at the organization's ledger currency precision.
- When a sale contains tracked inventory, it posts a separate COGS journal through the existing shared `PostFinancialJournalEntry` (Debit mapped COGS / Credit mapped Inventory). The existing revenue/receivable journal and its amount/idempotency remain unchanged.
- The COGS journal is linked by an immutable `sale_cogs` source row to the official ledger journal and the exact inventory + expense chart account IDs. This preserves historical accounts for future partial returns.
- Purchase payable posting acquires the Workspace row lock before resolving mappings, serializing it with Finance mapping revision writes.
- Tests/CI remain intentionally deferred until feature freeze; no local execution is claimed.
- Files changed: `app/Services/Financial/FinancialDocumentService.php`, this Progress file.
- Exact implementation parent: `1a6be52c32b5334773ecaf7c342f9fd2e75a8179`.
- Next: implement sale-return COGS reversal using the original `sale_cogs` link's account IDs and original stock movement cost; then update priced-stock Feature fixtures.


## Implementation checkpoint — partial sale-return COGS reversal

- Added `FinancialDocumentService::recordSaleReturnInventoryCost`. It requires Finance Manage, checks exact Tenant/Workspace ownership of the sale return, and reads only the original `sale_cogs` source link. Legacy sales with no original COGS source link are not assigned a fabricated reversal.
- Return cost is calculated exclusively from the shared `sale_return` inventory movement snapshots at the original WAC and currency. Missing/zero/foreign-currency snapshots, currency precision loss and cumulative return costs above the original sale COGS all fail closed.
- The reversal journal uses the exact historic inventory and COGS chart-account IDs captured on the original sale link, even when current mappings have changed.
- The new return COGS journal is posted through `PostFinancialJournalEntry` as Debit Inventory / Credit COGS, and its own immutable `sale_return_cogs` link is inserted in the same transaction. No existing journal is modified.
- `SharedOperationsService::returnSale` invokes this finance posting only when the original sale has a COGS link and this return restored tracked stock. The surrounding stock return/refund/loyalty transaction rolls back if finance authorization or journal posting fails.
- Updated existing sale/return Feature fixtures to provide explicit USD WAC unit-cost snapshots; added assertions for the original sale COGS journal and partial/full return historical account snapshots.
- Files changed: `FinancialDocumentService.php`, `SharedOperationsService.php`, `SharedOperationsServiceTest.php`, this Progress file.
- No tests/CI were executed by this step; all remain deferred until feature freeze as instructed.
- Exact implementation parent: `e80fef98736eae98aaaeea536d8aae0ae99cd926`.
- Next: inspect and harden inventory/WIP account mapping revision semantics when valued stock or WIP balances already exist; review FX and legacy-sale edge cases, then complete remaining production/project development before final test run.


## Implementation checkpoint — prevent control-account changes against open balances

- Inventory account remapping now checks the current effective account. Before an explicit mapping exists, the official system inventory control account `1200` is the effective baseline. A first mapping to that same account is allowed while stock exists; selecting a different account while any physical stock remains is rejected.
- After an explicit inventory mapping exists, changing it while physical stock is positive is rejected. This avoids silently moving the accounting control account while historical stock balances remain in place.
- WIP control account revision is rejected while any currency-specific WIP debit-minus-credit balance remains non-zero. COGS expense mapping remains revisable because historical sale/return links snapshot the exact accounts used.
- Added Feature coverage with a real priced stock balance proving a first mapping to system account `1200` is allowed and a subsequent change to `1300` is rejected without creating a second revision.
- No migration, financial journal or historical row was altered.
- No tests/CI were executed; validation remains deferred until the final feature-freeze phase.
- Files changed: `ManufacturingLedgerAccountMappingService.php`, `ManufacturingWorkflowTest.php`, this Progress file.
- Exact implementation parent: `388c3721f9d5f423da70cbe9e3e2fe4a126b9bc2`.
- Next: review opening stock valuation and WIP GL bridge semantics, then continue remaining production/project gaps before the final test matrix.


## Planned implementation checkpoint — production WIP and opening-valuation general-ledger bridge

- Plan recorded at branch HEAD `7789039ed198054cfd12052f32a76a255d15a2a6` before implementation.
- Verified gap: `manufacturing_wip_entries` is append-only and stores actual material / output / approved direct-cost values, but those entries do not yet link to balanced general-ledger journals. The costing policy document explicitly records this bridge as outstanding.
- Verified shared writer: `PostFinancialJournalEntry` validates Finance Manage, Tenant + Workspace, organization functional currency, exact Debit/Credit equality, active chart accounts, optional active branch, and idempotency. It must remain the only journal writer.
- Verified available control roles: `inventory_asset`, `work_in_progress_asset`, and `cost_of_goods_sold_expense`. Opening valuation currently records a zero-quantity movement and updates only the cost/currency snapshot; it does not change quantity or post a journal.
- Planned first slice:
  1. Add immutable, tenant/workspace-scoped source links between manufacturing WIP entries / opening-valuation movements and official ledger entries, with historical chart-account snapshots and unique source/idempotency constraints.
  2. Add a Finance-managed, immutable opening-balance offset account mapping restricted to active credit-normal equity leaf accounts. No generic equity account will be silently selected.
  3. Add a dedicated manufacturing costing ledger bridge service. Material issues post Debit WIP / Credit Inventory; finished output posts Debit Inventory / Credit WIP; approved actual labor/overhead/operation costs reclassify Debit WIP / Credit the exact expense category account used by the source transaction; opening valuation posts Debit Inventory / Credit the explicitly mapped opening-balance account.
  4. Invoke the bridge inside the existing surrounding inventory / manufacturing transactions so a failed journal rolls back the source movement and WIP mutation. Reuse shared writer, shared tenant context and Finance authorization; do not create a ledger or balance projection.
  5. Add focused Feature assertions for links, account snapshots, idempotent retries, cross-workspace rejection, unpriced legacy values, and no physical quantity change on opening valuation. Keep full suite / CI / security run deferred until feature freeze.
- Planned files: new `ManufacturingCostingLedgerService.php`; new immutable-link migration; `ManufacturingService.php`; `SharedOperationsService.php`; `ManufacturingLedgerAccountMappingService.php`; manufacturing controller/routes/UI mapping projection; focused manufacturing tests; costing policy docs; this Progress file.
- Accounting boundary: do not auto-post WIP variance / abnormal scrap until an explicitly approved offset account and policy exist. Do not invent a default offset or FX rate. WIP reversal remains a separate source-aware workflow because physical inventory and downstream output must be corrected together; do not issue a GL-only reversal.
- No tests or CI have been run for this slice. No code change has been made yet.
- Exact next step: finish reading the mapping validation / controller contract and shared journal source requirements, then implement the immutable link migration and bridge service as one small checkpoint.


## Implementation checkpoint — explicit opening-valuation offset account

- Latest code checkpoint before this Progress update: `e3a1c6d285487ee8ba992661ce6cfb69b2f9905b`.
- Added `opening_balance_equity` as a separate Finance-managed account mapping role. It accepts only an active, same-Tenant/same-Workspace, leaf chart account of type `equity`, normal side `credit`, and without financial-account/category bindings.
- Manufacturing mapping page now exposes eligible equity accounts separately from asset and expense accounts. The controller validates the additional role; the mapping service still uses append-only revisions, workspace row locking, idempotency, and Audit.
- Added Feature assertions to the existing account-mapping test for account type, credit-normal validation path, mapping persistence, page projection and audit count. This test has been written but intentionally not executed before feature freeze.
- No migration was required for this slice because mapping roles are stored as a string and existing immutable mapping history remains unchanged.
- Files changed in this slice: `ManufacturingLedgerAccountMappingService.php`, `ManufacturingController.php`, `resources/js/pages/workspaces/manufacturing/index.tsx`, `ManufacturingWorkflowTest.php`, this Progress file.
- No tests, build, static analysis, Security Audit or GitHub Actions were run. Last validated SHA remains `none`.
- No migration has been added in this slice.
- Capability progress: this account-mapping prerequisite is implemented in code; the WIP/opening valuation journal bridge itself remains unimplemented. Overall mission completion is not yet quantifiable from verified evidence; do not report a guessed percentage.
- Exact next step: implement the immutable source-to-journal link and journal-posting integration for material consumption/output and opening valuation, invoking `PostFinancialJournalEntry` within the existing surrounding DB transactions. Then handle actual direct-cost reclassification only after confirming the source expense chart account is traceable. Do not post WIP variance/abnormal scrap without approved account policy; do not create GL-only reversals.


## Audit checkpoint — project accounting and shared journal authorization

- Branch code checkpoint entering this audit: `4d982db8183b788830dd72d5307e4bcff3cb8b88`.
- Project accounting service and workflow tests have been statically reviewed. Existing implementation includes contract creation/revisions/approval/cancellation, capped guarantees and release, immutable WBS revisions and stage-weight approvals, progress report submission/rejection/correction/approval, daily logs, ledger allocations, valuation approval, shared-ledger posting, partial settlements, advance recovery, retention release, and private document integrity/branch-gated downloads.
- Existing project workflow tests explicitly cover unused advance carry-forward after contract revision, revised contract caps, default advance/retention recovery clamping, weighted leaf-stage progress, shared-ledger valuation and retry-safe partial settlement, multi-milestone corrections with partial receipts, capped/idempotent guarantee issuance/release, currency precision, private-document integrity and branch isolation, tenant isolation, and impossible dates. These are source/test-presence observations only; none were executed on current HEAD.
- Important integration blocker found for production journal bridge: `PostFinancialJournalEntry::execute()` always calls `FinancialAccountAuthorization::assertCanManage(..., true)`, requiring Finance Manage for the actor. Material issue and finished-output workflows are currently authorized through Manufacturing Manage and can be performed by a production operator without Finance Manage. Direct cost entry itself already requires Finance Manage. Do not bypass this control, impersonate a finance user, or weaken the shared writer. A safe design must add an explicit, narrowly scoped domain-posting authorization path in the shared financial layer (or require an authorized finance actor/approval at the posting boundary) while preserving chart-account mapping control, source audit and actor identity. This is a dependency before automatic material/output GL posting can be enabled.
- No changes were made to project accounting during this audit; no project behavior was duplicated or rewritten.
- No tests, builds, static analysis, Security Audit or Actions were run. Last validated SHA remains `none`.
- Exact next step: resolve the journal authorization boundary without weakening Finance permissions; then implement the WIP/stock source-journal link with atomic posting for material issues and finished outputs. Keep opening valuation fail-closed until both inventory and explicitly mapped credit-normal equity accounts exist. Keep variance/abnormal scrap and GL reversal blocked until their source-aware policies and permissions are implemented.


## Implementation checkpoint — manufacturing GL bridge, variance mapping and source-aware WIP reversals

- Latest code HEAD entering this checkpoint: `508661e3ad56f24cb07bc654aa0112348394b97a`; branch: `assistant-2-manufacturing-costing`. This is 63 commits ahead of the mission base `49554381f121d244cc5a21da8985665042eaf0f4`, 0 behind. No other branch was modified.
- Added immutable Tenant/Workspace-scoped `manufacturing_cost_ledger_links` with unique source, WIP row, inventory movement and idempotency constraints; composite FKs preserve scope and immutable triggers prevent update/delete.
- Material issue now posts Debit WIP / Credit mapped Inventory, and finished output posts Debit mapped Inventory / Credit WIP, inside the original stock/production transaction. WIP source amount, quantity, unit cost, currency, creator and exact inventory movement are checked before the shared journal is posted.
- Added the narrow `PostFinancialJournalEntry::executeForManufacturing` path. It accepts only source-backed material issue/output rows and rechecks active Tenant/Workspace membership, Manufacturing Manage, entitlement, order source, actor and exact branch. The ordinary `execute()` path continues to require Finance Manage.
- Added Finance-managed `opening_balance_equity` and `wip_variance_expense` mapping roles. Opening valuation posts Debit Inventory / Credit explicitly mapped equity without changing physical quantity. Approved residual WIP variance posts Debit expense / Credit WIP with a required Finance reason and fails closed if the dedicated expense mapping is absent.
- Direct actual labor/overhead/operation cost is capitalized only when the original expense transaction has exactly one matching active expense chart line for the exact amount. Planned rates/time logs do not create WIP. FX mismatches and precision loss fail closed.
- Added immutable `manufacturing_wip_reversals`. The current exposed workflow reverses finished-output receipts and direct-cost capitalization using historical account snapshots; output reversal is atomic with a compensating stock movement and reduction of order produced quantity. It is rejected when later non-zero stock movements exist, stock is reserved/insufficient, order is completed/cancelled, or the weighted-average cost cannot be restored exactly.
- The manufacturing order page exposes the controlled reversal form only to users with Finance Manage. New tests were added for opening-valuation GL posting, source journal links on material/output, mapping fixtures, and output reversal/idempotent retry.
- Material-issue reversal remains intentionally disabled. The current schema does not record per-issue allocation to reservation rows or per-issue scrap, so an exact reservation/consumption correction cannot yet be reconstructed safely. Do not bypass this gate; implement immutable issue-to-reservation allocation history and source-level scrap snapshots first.
- Static review found and corrected the production-output WIP insert ID, source movement matching, WIP reversal journal source ID, branch scope on output reversal, and retry order for stock reversal. No PHPUnit, build, TypeScript/PHP static analysis, Security Audit or Actions were run in this checkpoint, per owner instruction to defer tests until Feature Freeze. Last validated SHA remains `none`.
- Project accounting remains a statically reviewed existing workflow; no duplicated project ledger or conflicting project implementation was introduced.
- Remaining before Feature Freeze: immutable material issue/reservation allocation plus safe issue reversal (or keep it explicitly disabled if the policy owner chooses not to support it); add negative-path coverage for wrong branch, altered source, later stock use, partial reversal bounds, missing mapping and rollback; update all rollout docs; perform complete code review.
- Final stage only: exact-SHA MySQL 8.4 test suite, PHP lint/static analysis, frontend type/build, security audit, migration/rollback/concurrency matrix, GitHub Actions; fix all failures and rerun. Then create a Draft PR into `development` without merging. Do not change `main`, do not delete branches and do not force-push.

## Implementation checkpoint — full source-aware material-issue reversal and fail-closed regression coverage

- Code HEAD entering this checkpoint: `c0a59f1554af781a3594bfcfeaa918db04c80851`, branch `assistant-2-manufacturing-costing`, compare status at that point: 91 commits ahead / 0 behind from mission base `49554381f121d244cc5a21da8985665042eaf0f4`. No other branch was modified.
- Added immutable reservation lineage: new reservation rows maintain consumed/released quantities; every new material issue stores FIFO allocation rows against exact reservation IDs with per-allocation scrap. Old or mixed-history reservations/issues remain explicitly incomplete and are not source-reversible.
- Reservation release reconciles and increments per-row released quantities when the lineage is complete; legacy reservations still follow the prior aggregate release path but remain incomplete.
- Added immutable reversal-allocation rows linking each material-issue reversal to the exact original reservation allocations and scrap slices.
- Full material-issue WIP reversal is wired through ManufacturingService, SharedOperationsService, and ManufacturingCostingLedgerService: it restores stock at exact original WAC, re-reserves the same quantity, decrements source consumed/scrap totals, reverses each reservation slice, posts the opposite WIP/Inventory journal via the shared writer using historical control-account snapshots, and creates a new immutable audit/source reversal. It is full-only.
- Fail-closed conditions include incomplete legacy allocation history, later non-zero inventory movement for the source product/warehouse, later production output that may already have capitalized the source WIP, released source reservation, invalid branch/source creator, mismatched stock movement/WAC/currency, insufficient WIP, mismatched reservation allocation totals, or a historical GL/account snapshot mismatch.
- Added a positive Feature scenario covering full issue reversal, reservation and scrap restoration, stock/WIP/GL reconciliation, historical account direction, immutable allocation rows, and idempotent retry. Added a negative scenario proving a later stock movement rejects reversal without changing inventory, reservations, reversal history or ledger count. The tests are written but not executed.
- Updated source resolver checks to validate exact item/warehouse/creator/quantity/cost/currency for output and material issue reversals, plus the direct-cost source journal ID and amount. Reversal allocation creator and reservation IDs are also checked.
- The costing policy documents the full-only material reversal boundary. Legacy/incomplete and partial issues remain blocked.
- The shared financial writer now independently validates the order branch, active branch membership, exact warehouse branch, source WIP, stock movement, and exact WIP/Inventory journal lines. Ordinary finance journal posting still requires Finance Manage.
- The shared stock reversal path revalidates the original production output and material issue identity, source movement, actor, item, warehouse and exact order branch before compensating stock.
- No PHPUnit, build, PHP/TS static analysis, Security Audit, concurrency test or GitHub Actions run. Last validated SHA remains `none`.
- Project/contract accounting was only statically reviewed and remains existing shared-ledger functionality; no parallel project ledger was introduced.
- Remaining before Feature Freeze: static review of new migrations, rollback order, idempotency and concurrent retry behavior; review mapping-change and WIP close interactions; final test additions for legacy/incomplete issue history, branch mismatch, missing account mappings and rollback on writer rejection; then complete migration/test/build/security/CI validation.
- At Feature Freeze: run exact-SHA MySQL 8.4 migration + feature suite, PHP lint/static analysis, TypeScript/build, Security Audit, concurrency/rollback matrix and GitHub Actions; fix all failures and rerun. Create a Draft PR into `development` only after green validation. Do not merge it. `main`, `development`, and other assistant branches remain untouched.


## Recovery checkpoint — post-reversal static reconciliation (2026-12-06)

- Current dedicated work branch: `assistant-2-manufacturing-costing`; repository: `moeinmehrabanstarboy/lenya-ci-public`.
- PR #64 (`assistant-2-manufacturing-project-accounting`) is closed and merged into `development`; its historical test evidence is not evidence for this costing branch.
- Current branch comparison against `development`: **116 commits ahead, 2 commits behind**; merge base `77be2108a658aa12c58c828d0fa9e76277bc105c`. Do not fast-forward or overwrite either ref; reconcile the two newer development commits during final integration review.
- Static inspection confirms source-aware WIP reversal journal links for `production_output`, `direct_cost`, and `material_issue`, including validation of original and compensating stock movements, quantity/cost/currency/creator/branch lineage, and historical chart-account snapshots.
- The branch includes immutable `manufacturing_wip_reversals` and `manufacturing_material_issue_reversal_allocations` migrations with scoped composite foreign keys, uniqueness/idempotency constraints, and update/delete protection. A later scrap-snapshot migration preserves reversal source details.
- Material issue reversal is full-only and fails closed for legacy/incomplete allocation history, later stock movements/output, released reservations, insufficient WIP, and source/account mismatches. Do not loosen these gates without a separately designed and tested re-costing model.
- Manufacturing costing/order pages contain corresponding projections/actions; the branch also contains inventory sale COGS posting and partial sale-return COGS reversal using historical account snapshots.
- Costing policy remains: perpetual moving weighted average; exact decimal arithmetic; unknown legacy stock requires audited opening valuation; no implicit FX; no guessed abnormal-scrap threshold or account; posted history is immutable.
- **Not implemented by policy choice / owner decision required:** cross-currency FX conversion and abnormal-scrap expense treatment. Keep these paths blocked; do not invent rates, thresholds, or chart-account mappings.
- **Validation state:** no tests, builds, static analysis, Security Audit, concurrency tests, or Actions were run on this branch during the current development phase, per instruction to defer comprehensive testing until Feature Freeze. Last validated SHA remains `none`.
- The validation workflow intentionally supports manual dispatch for this branch at Feature Freeze; the automatic push trigger remains scoped to the prior manufacturing-project branch. Do not trigger the full matrix before feature freeze.
- No changes were made to `main`, `development`, or another assistant's branch; no branch was deleted, force-pushed, or rewritten.
- Next: complete static review of source journal/WIP reversal edge cases and project-accounting integration, reconcile the two development-only commits without dropping branch work, update rollout documentation, then freeze and run exact-SHA validation. Create/update a Draft PR targeting `development` only after green validation; do not merge without owner approval.


## CI validation checkpoint — exact-branch regression run (2026-12-06)

- Validation PR: #69, Draft, head `assistant-2-manufacturing-costing`, base `development`. It is for validation only and must not be merged as part of this test run.
- Source fixes discovered by CI:
  - MySQL 8.4 rejected an automatically generated over-length FK identifier in the issue-allocation migration. Both issue-allocation migrations now use explicit short constraint names: `mfg_issue_alloc_created_by_fk` and `mfg_issue_rev_alloc_created_by_fk`.
  - Tax and Loyalty test fixtures that created tracked stock without a cost now seed a positive `2.0000 USD` unit cost. Production costing guards remain unchanged; no zero/catalog-price fallback was introduced.
  - Pint import ordering, same-namespace import, CarbonImmutable and spacing findings were corrected.
  - TypeScript found the Manufacturing mapping empty state passed multiple JSX children to a component typed to accept a single string. It now concatenates the conditional description and suffix into one string child.
- Validation evidence before the latest Oxfmt formatting commit:
  - On commit `2b849d235c8337e19bb3198c73e64d3362f0a44f`, the SQLite receipt integrity tests, SQLite workflow regression tests, and SQLite migration rollback/reapply all passed.
  - MySQL 8.4 full migrations passed on this commit; the full Laravel suite was still running when the subsequent style workflow updated the branch.
  - Composer and npm dependency audits passed.
  - Static PHP Pint check passed for 20 changed PHP files; frontend lint reported no warnings/errors in 197 files.
  - Static quality then stopped at the changed-file Oxfmt check because the just-fixed React file had not yet been formatted. TypeScript did not complete in that run.
  - Payment workflow on prior commit `9b4b7d02e81cea784c96eca766f86e0fe3db811d` completed successfully, including Vandar tests and payment formatting; it is not the final exact-HEAD payment result.
- Oxfmt workflow formatted the manufacturing page and created commit `838d8d1b25332a559c34c99345e0778933ce5aa7`. This is a formatter-only change to `resources/js/pages/workspaces/manufacturing/index.tsx`; the JSX single-string fix is retained.
- GitHub marked Actions runs triggered by the formatter bot as `action_required`; the next exact-HEAD validation is being triggered by a maintainer-authored PR update. Do not treat those bot-gated runs as passes.
- No changes were made to `development` or `main`; no assistant branch was deleted, force-pushed, or rewritten. Keep PR #69 Draft and unmerged.
- Exact final validation still required on the post-format HEAD: full MySQL 8.4 Laravel suite, MySQL rollback/reapply, static PHP/ESLint/TypeScript/Oxfmt, frontend contracts/build, payment tests and security audits. No full-suite pass is claimed yet.


## Exact-SHA validation and integration preparation — 2026-12-06

- Revalidated branch head before integration preparation: `4b7d836bb37b6410b462ba80a361238c719fbcb0`. Current branch PR is #69 against `development`; keep it Draft and do not merge without owner approval.
- Full MySQL 8.4 Laravel suite completed: **671 passed, 1 failed, 1 skipped (5,139 assertions)**. The sole failure is outside Assistant 2 scope: `Tests\\Feature\\Financial\\ChequeManagementTest`, line 507, expecting `weightedDayOffset = -9` while the test returned `-10`. It reproduced in both the `operations-mysql` and `assistant-2-validation` runs. Do not edit the cheque implementation/test from this workstream; coordinate with Assistant 1/owner.
- Assistant 2 manufacturing feature scenarios visible in the same MySQL run passed, including multi-level BOM production, branch scoping, output/WIP/GL reconciliation, full material-issue reversal, direct-cost reversal, and fail-closed legacy/later-stock reversal cases.
- Green exact-SHA checks on `4b7d836`: standard `tests` workflow; Assistant 2 quality (SQLite workflow regression and receipt-integrity tests, SQLite migration rollback/reapply, Wayfinder, PHP Pint, ESLint, TypeScript, Oxfmt, frontend contracts, production build); payment tests/formatting; Composer and npm dependency audits; MySQL migrations; and MySQL latest-three-migration rollback/reapply. The aggregate Assistant 2 workflow remains failed solely because its full MySQL suite contains the cheque assertion above.
- Concurrency evidence remains incomplete: current application code uses row locks/idempotency and sequential regression coverage, but a true independent-connection/process race test has not yet been demonstrated. Do not claim concurrency validation is complete.
- Integration reconciliation: `development` was exactly two commits ahead of merge base `77be2108a658aa12c58c828d0fa9e76277bc105c`; the two commits added only `AGENTS.md` and `docs/coordination/branch-governance.md`. These were reconciled into this branch with merge commit `99276e83044b08a3d68901375fc35ce4c916b631` (parents: prior Assistant 2 head and development head `d9c1f05c54cc0e32863f85e79b450eac05482c2a`). No application code from another assistant was merged.
- Policy gates retained: FX conversion and abnormal-scrap accounting remain blocked until approved policy/source/account mappings exist; no guessed rates, scrap thresholds, or GL accounts were introduced. Material issue reversal remains full-only and fails closed where source history is incomplete.
- **Merge readiness:** code review and Assistant 2-specific checks are substantially complete, but this PR is **not fully green / not ready to mark Ready for review** until the cross-workstream cheque failure is corrected by its owner and the complete MySQL suite passes, and the concurrency test gap is either closed or explicitly accepted by the project owner. Do not merge this PR.


## Final exact-HEAD CI result — 2026-12-06

- Exact branch HEAD tested: `f2d4d7faef7ecc49756f8a95f48803420dd27482` (the two commits after the last application-code snapshot only reconciled the governance docs and recorded validation evidence).
- All GitHub Actions workflows attached to that HEAD completed successfully: `assistant-2-validation` (quality, MySQL 8.4, payment, security), `operations-mysql`, `tests`, `payment-gateway`, and `security-audit`.
- Full Laravel suite against MySQL 8.4: **672 passed, 1 skipped, 5,155 assertions**. Full migration run passed; rollback of the latest three migrations and reapply passed. The independent `operations-mysql` run produced the same suite result and passed.
- Manufacturing scenarios in the MySQL suite passed, including multilevel BOM, branch authorization/isolation, WIP and shared-ledger posting/reconciliation, source-aware output/material/direct-cost reversal, and fail-closed reversal boundaries.
- Static/Frontend checks passed: Wayfinder generation, PHP Pint, ESLint, TypeScript, Oxfmt, frontend contracts, OpenAPI lint, production build; SQLite receipt/workflow regression tests and SQLite migration rollback/reapply passed. Payment and Composer/npm security audits passed.
- A prior full-suite run on application-code SHA `4b7d836bb37b6410b462ba80a361238c719fbcb0` had a single `ChequeManagementTest` weighted-day assertion mismatch (-10 vs -9); the exact-HEAD runs above passed that test without a cheque-code change in this workstream. Preserve the earlier observation for Assistant 1's timezone-sensitive test review; do not modify that module here.
- Integration preparation is clean: `assistant-2-manufacturing-costing` is 157 commits ahead and 0 behind `development`; GitHub reports the PR mergeability state as `clean`. PR #69 remains open and Draft; no merge was performed.
- Remaining review note: the current tests exercise row-lock/idempotency and rollback behavior, but the CI matrix does not yet demonstrate an independent-process concurrency stress test for simultaneous inventory/WIP races. Treat this as a clearly disclosed review gap; do not represent sequential coverage as full race-condition proof. FX and abnormal-scrap accounting remain blocked by deliberate policy gates until the owner approves source/rate/account policies.
