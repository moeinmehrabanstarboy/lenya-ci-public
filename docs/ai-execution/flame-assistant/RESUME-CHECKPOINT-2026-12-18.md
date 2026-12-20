# Flame Full Application Intelligence — Resume Checkpoint

**Updated:** 2026-12-18 (latest implementation checkpoint)  
**Repository:** `moeinmehrabanstarboy/lenya-ci-public`  
**Work branch:** `feature/flame-full-application-intelligence`  
**Exact feature HEAD at prior checkpoint:** `5c136aaee2c4ceb810f40774e824cc47bae3dba8`  
**PR:** #166 — open, Draft, unmerged; target `development`.

## Branch safety and synchronization

- `development` latest observed HEAD: `fa06aa9ad127955ebd0a4fc7f213f7d3ee14425c`.
- `main` latest observed HEAD: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature and development have diverged from merge base `0339f608ea3055254128e7008210a1311838a14d`; latest comparison at the prior poll was 453 commits ahead / 413 behind, and development has since advanced again.
- Do not merge, rebase, cherry-pick, force-push, or modify `development` / `main`. Resolve divergence only with an explicit user-approved plan.

## Implemented capabilities

- Allowlisted, permission-filtered navigation across the main application domains, including branch-aware Hospitality, Restaurant and Gaming destinations.
- Owner-only personal-account navigation through short-lived signed relative links, with authenticated ownership checks and existing audited tenant switching.
- Read-only personal-finance summaries scoped to the user's own personal tenant; currencies remain separate and ranges are bounded.
- Read-only Hospitality, Restaurant and Gaming operational overviews using existing domain services and branch authorization; outputs omit guest/player identity, contact, notes, payment details and ledger identifiers.
- Expanded Workspace read/write tools across shared operations, inventory, manufacturing, payroll, project accounting, loyalty and vertical workflows. Writes use existing preview/approval/snapshot/idempotency/audit lifecycle; high-risk and unknown-risk operations remain fail-closed.
- Added revision-checked Restaurant menu-item update and limited Hospitality folio status aggregates.
- Tool catalog currently documents 90 source-level tool keys / 58 writes. Navigation registry has 89 destinations (75 Workspace + 14 private-account); the separate page inventory contains 131 React pages. These counts do not imply complete page-operation coverage.
- Flame visual source remains untouched in this workstream.

## Remaining implementation

1. Finish durable dependent workflow orchestration: parent/step persistence, sequential advancement, an independent approval gate for every write, revalidation of actor/tenant/workspace/branch and permissions, idempotency, append-only audit, bounded retry/recovery, status and cancellation. Do not execute later steps autonomously.
2. Complete page-by-page reconciliation of all 131 pages against real domain services, permissions, forms and approval lifecycle. Prioritize missing safe reads and low-risk configuration writes.
3. Keep personal-finance writes, ledger posting/reversal, payments/refunds/cash settlement, tax/fiscal submission, payroll PII, credentials/security changes and external irreversible effects human-only until dedicated policies and approvals exist.
4. Resolve existing CI failures at their root; do not weaken authorization, privacy, risk or idempotency assertions.
5. Perform final full SQLite + MySQL 8.4 suites, migration rollback/reapply, PHP/static checks, frontend contracts/build, browser/API/action lifecycle and security checks only after implementation is complete.

## CI state observed

- Security Audit run `50202849410` on feature HEAD `91062b8d...`: **success**.
- SQLite full suite run `50202849376` on feature HEAD `91062b8d...`: **in progress** at last poll.
- MySQL 8.4 full suite run `50202849323` on feature HEAD `91062b8d...`: **in progress** at last poll.
- Earlier run `50201116183` tested code SHA `6fdbb229...` (not the current HEAD) and failed with two test errors: trusted-context fixture in `AiExtensionRegistryTest` and `LoyaltyReadToolProviderTest` preview. The later exact-head run must be inspected before diagnosing these as current failures.
- Earlier MySQL run `50201116198` also failed; migration rollback/reapply succeeded. Its complete test failure summary still needs inspection.
- Browser, live-model, Persian voice and staging-load checks were skipped by workflow conditions; they are not passes.

## Next actions

1. Poll the exact-head SQLite and MySQL runs and inspect logs if they fail.
2. Diagnose the two earlier errors without relaxing the registry's trusted-conversation checks or loyalty's workspace permission checks.
3. Continue the durable workflow implementation and 131-page audit; update this checkpoint after each stable tranche.
4. Keep PR #166 Draft/unmerged. Do not touch `development` or `main`.


## Continued implementation — personal finance page reads

**Implementation commits after the previous checkpoint:**
- `7e42a7c625c25623060eec7aa04146ffe999739d` — add owner-scoped personal-finance page read provider.
- `6e05e8ce41f828624ca71c05e47a1626ae11beea` — register the provider.
- `2f625eeadcc53ceeb4e7698ed0575466d63e0a10` — normalize bounded recurring collections and add account selectors.
- `0732a8e17e9b3ca836956f0949518cec02bf7104`, `82dcec1a26124a8e680719819eefc821b03fda64`, `48e5d66b99f867a6fcb6afd1a6e0a9ee7463a652`, `b6084c6816cd227e8ed9e22b9d46cd95f0698ff0` — update page/operation/action documentation.

Five read-only tools now cover the personal-finance Accounts, Transactions, Budgets, Goals and Recurring pages. They require a trusted private conversation, derive the personal Tenant from the authenticated actor, pin the personal Workspace ownership fields, restore the previous request Tenant context, and re-check personal-account authorization. Results are bounded; transaction rows omit account references and ledger IDs; recurring rules are described as reminders only.

**Current limitation:** these five pages are read-covered only. Personal-finance create/update operations are not yet exposed to Flame because `ActionLifecycleService` intentionally requires a Workspace conversation and a separate owner-scoped lifecycle is needed. Posted ledger transactions remain immutable and are corrected only through domain reversal. No hard-delete tool was added.

**Current documented catalog:** 95 source-level tool keys / 58 writes (the new tranche adds five reads and no writes). The 131-page inventory is still not fully audited or CRUD-complete.

## Updated branch state

- Feature branch HEAD at checkpoint update: pending final read-back.
- `development` observed HEAD: `5a5f39fe09a21e52eff15ad834e8271422e527cb`.
- `main` observed HEAD remains `0339f608ea3055254128e7008210a1311838a14d`.
- Latest comparison before these docs-only commits: feature was 454 ahead / 419 behind `development`, diverged at merge base `0339f608ea3055254128e7008210a1311838a14d`. Recheck before any future code tranche.
- PR #166 remains Draft and unmerged; its head advances with this branch.
- No tests were run in this tranche, per request to defer the full verification phase until implementation is complete. These changes remain unverified until the final test phase.

## Next implementation order

1. Build a dedicated personal-account write lifecycle (private scope, owner binding, preview snapshot, approval, revision/expiry checks, idempotency, append-only audit, execution lock, and replay protection) before exposing any personal-finance writes.
2. Audit all 131 page modules against routes, controllers, domain services, forms, policies and side effects; map every page operation to read / approved create-update-transition / human-only / not-supported.
3. Add page-specific read and write providers only through existing domain services. Expose archive/deactivate/soft-delete only where domain semantics support it; keep irreversible hard deletion, ledger posting/reversal, payments, tax submissions, credential/security changes and external side effects human-controlled unless dedicated high-risk policies exist.
4. Implement dependent durable workflow parent/step persistence after the page-operation audit defines its action contracts.
5. Run the complete SQLite/MySQL/static/browser/security verification only after the requested coverage work is complete.


## Continued implementation — personal finance calendar read

- Commit `52262c856d29acee0509630b6737672926edfab3` adds `personal.finance.calendar.read` to `PersonalFinancePageReadToolProvider`.
- The tool resolves only the authenticated actor's personal Tenant/Workspace inside a trusted private conversation and restores the previous Tenant context through the existing guard.
- It reads the current Solar Hijri month and returns at most 100 transaction events, 100 active savings-goal deadlines and 100 active budget-boundary events (300 combined). It omits database IDs, account selectors and payment references; no mutation or ledger posting is possible.
- `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md` and `PAGE_CAPABILITY_INVENTORY.md` record the new read coverage. Calendar is read-covered only; it is not CRUD-complete.
- Tests remain intentionally deferred until implementation closeout, as requested. This new provider path is not yet verified by a test run.

## Current exact branch synchronization

- Feature HEAD before these documentation updates: `52262c856d29acee0509630b6737672926edfab3`.
- Previously observed `development`: `5a5f39fe09a21e52eff15ad834e8271422e527cb`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Previous compare: 462 ahead / 419 behind, diverged at `0339f608ea3055254128e7008210a1311838a14d`. Recheck before next code tranche.
- PR #166 remains Draft/unmerged. Neither `development` nor `main` was modified.


## Personal finance calendar implementation and tests

- `52262c856d29acee0509630b6737672926edfab3` — add owner-scoped `personal.finance.calendar.read` to `PersonalFinancePageReadToolProvider`.
- `fcec244fedf7247086670f7dba92cf105396f613` — add `PersonalFinancePageReadToolTest` for private-only discovery, owner scope, bounded/read-only response and Tenant-context restoration. Tests are authored but not run, per requested end-of-work verification sequence.
- Updated `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md` and `PAGE_CAPABILITY_INVENTORY.md`; catalog count is now 96 source-level keys / 58 writes. Personal Finance now has bounded reads for all eight page families (dashboard summary, accounts, transactions, budgets, goals, recurring, calendar and reports summary). This is read coverage only, not CRUD completion.
- Current calendar behavior: Solar Hijri current month; maximum 100 transactions, 100 active goal deadlines and 100 active budget boundaries; 300 combined. No mutation, internal record IDs, account selectors or payment references.

## Outstanding work remains

1. Dedicated owner-scoped personal-finance preview/approval lifecycle for safe non-ledger writes (accounts, budgets, goals, recurring), with actor ownership, snapshots, expiry, idempotency, append-only audit, locking and replay protection.
2. Full route/controller/service/policy audit and operation mapping for all 131 page modules. Current inventory is a baseline; most pages remain partial or unaudited.
3. Durable dependent workflow parent/step persistence with independent approvals and per-step reauthorization.
4. Final full SQLite + MySQL 8.4, migrations, PHP/static, frontend build/contracts, browser/action lifecycle and security checks after implementation is complete.

- Last observed feature implementation commit at that checkpoint: `fcec244fedf7247086670f7dba92cf105396f613`.
- `development` and `main` remain untouched; PR #166 remains Draft and unmerged. Branch divergence must be rechecked before subsequent work.


## Expanded page-operation audit — 2026-12-18

- Audited and documented 61 of the 131 page modules at route/controller/operation level: all 8 Personal Finance pages, all 11 Hospitality pages, all 8 Restaurant pages, all 9 Gaming pages, and 25 Core/Auth/Settings/Invitation/Plans/Growth modules. The remaining 70 page modules still need the same reconciliation.
- Audit artifacts are in docs/flame/PAGE_CAPABILITY_INVENTORY.md. High-impact financial, security, guest/player PII, public publishing, subscription and external-side-effect operations remain explicitly human-only unless a dedicated capability is already registered.
- Latest audit commit: f5efcd25d34847c80aba81337e9b204906bffe26.
- Calendar regression test is present but no tests have been executed; final verification remains deferred until the implementation phase closes.

## Next implementation focus

1. Continue route/controller/domain-service audit for Store, Workspace operations, Finance, Payroll, Projects, Manufacturing, Branches, Data Exchange and Integrations (70 page modules remain).
2. Implement the dedicated personal-account lifecycle only after its orchestration and trusted private-context integration can be made end-to-end; do not expose writes through a partial adapter.
3. Implement safe, domain-backed missing reads and approved low-risk writes identified by the remaining audit.
4. Add regression tests alongside each capability and run the complete verification matrix only at final closeout.


## Full 131-page inventory mapping completed — 2026-12-18

- All 131 React page modules are now enumerated and mapped to route/controller families and operation boundaries in `docs/flame/PAGE_CAPABILITY_INVENTORY.md`.
- Coverage breakdown: Core 3; Authentication 7; User settings 3; Invitations 1; Plans 1; Admin/Growth 10; Hospitality 11; Restaurant 8; Gaming 9; Personal Finance 8; Store 19; Workspace 51. Sum: 131.
- This completes the page inventory/mapping pass, not full CRUD integration. High-impact operations are explicitly human-only; remaining AI gaps include owner-scoped personal-finance writes, more detailed safe reads, and further low-risk approved writes. Every new tool still requires service-level scope/privacy checks and regression coverage.
- The Personal Finance Calendar read now includes the savings-goal currency. Commit `ac667b51f7c93ae51b292219390bfba7ad47cb3d`.
- Latest inventory mapping commit: `2821411bfe89f3a1ae9d5712ee0a8d45efe0fe0a`.
- `PersonalFinancePageReadToolTest` is authored but has not been executed. Full tests remain deferred to final verification.


## Latest branch synchronization and checkpoint correction — 2026-12-18

The interim 61/131 audit note above is superseded by the completed inventory mapping section: all 131 of 131 page modules have now been mapped to route/controller families and operation boundaries. This does not mean all operations are AI-enabled or verified.

- Feature branch HEAD observed before this checkpoint correction: `f070d9540a8767081f1a51f51a07ada6a533802e`.
- `development` HEAD: `5a5f39fe09a21e52eff15ad834e8271422e527cb`.
- `main` HEAD: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare status: diverged; feature is 486 commits ahead and 419 behind `development`; merge base remains `0339f608ea3055254128e7008210a1311838a14d`.
- PR #166 remains open, Draft, unmerged, targeting `development`. No rebase/merge/cherry-pick was performed; `development` and `main` remain untouched.
- The full verification phase has not started. `PersonalFinancePageReadToolTest` is added and pending execution; all test suites are reserved for final closeout as requested.


## Workspace Financial Accounts directory read

- Commit `ee6bd4a5e0badcd5bf0db8675c5c3e7042adb267` adds `finance.accounts.read` to ActionsToolProvider. It requires finance.view, returns at most 100 entries, and filters branch-only users to their active assigned branches; workspace-wide accounts are excluded for branch-only users. Institution names, account numbers, reference hints, balances and ledger details are never returned.
- Commit `d60b53f9306878c498e2ca9006b9af85d4e24211` adds `FinancialAccountDirectoryReadToolTest` for tool discovery and privacy field exclusions. It has not been run yet.
- Catalog count is now 97 distinct keys / 58 writes; ActionsToolProvider is 29 definitions (26 reads / 3 writes).


## Payroll component directory read

- Commit `a599f0d63165a08c62600a22760955fd327c8604` adds `workspace.payroll.components.read` to PayrollActionToolProvider. It uses PayrollAuthorization::branchScope and exposes active component code/name/type/branch only; default amounts, tax/insurance flags, formulas and employee data are excluded.
- Commit `53c0bb48adeca2f69c6e249437ff5f4a15485da3` adds regression coverage to PayrollActionToolProviderTest and updates the existing definition-count assertion. No test has been executed yet.
- Static catalog count is now 98 distinct keys / 58 writes; PayrollActionToolProvider exposes one approved write and one read.


## Catalog reconciliation and payroll component read follow-up

- Exact provider inventory reconciled in `ACTION_CATALOG.md`: 98 distinct source-level keys / 58 executable writes. ActionsToolProvider 29 (26 read, 3 write); SharedOperations 22 writes; VerticalOperationsAction 20 writes; ProjectAccounting 4 writes; Manufacturing 4 writes; LoyaltyAction 4 writes; PayrollActionToolProvider 2 (1 read, 1 write); plus vertical reads 3, private finance reads 7, Loyalty aggregate read 1, form draft 1 and navigation 1.
- `workspace.payroll.components.read` is a bounded active-component directory with code/name/line type/branch only; no default amounts, tax/insurance flags, formulas or employee data. Its test was added in commit `53c0bb48adeca2f69c6e249437ff5f4a15485da3` and has not run.
- The 131 route-page inventory is complete; the shared Payroll components.tsx module is separately mapped and is not included in the 131 page count.


## Workspace member directory read

- Commit `172ab5d69f695747f60c4e08dfedb940347dfec1` adds `workspace.members.directory.read` to ActionsToolProvider. It requires members.view, returns up to 100 active members and exposes name/role/status only; email, phone, invitation tokens and permission internals are excluded.
- Commit `5d21b4f07fb8dc29c739f04c1cfb6ca00312e57d` adds WorkspaceMemberDirectoryReadToolTest; `cc6312554a31b5d0d8d49e9a15b67957273571f3` removes an unused binding; `e43c15d72a0053744ca8ad4d22e010a8bade993f` makes assertions order-independent. No tests have run yet.
- Catalog count is now 99 distinct source-level keys / 58 writes; ActionsToolProvider is 31 definitions (28 reads / 3 writes).


## Branch transfer status read

- Commit `1ff82c4b99df14a130809899a574725884dd9ae3` adds `workspace.branch.transfers.read` to ActionsToolProvider. It uses BranchOperationTransferService::pageData, requires operations.view and owner/admin/manager role, and returns bounded status/branch/timestamp/item-count metadata only. It does not expose cross-branch transfer mutations.
- Commit `f53234cf8b8726795921cea18c7d8cbe9b2eef75` adds BranchTransferReadToolTest for the output contract; no test has run yet.
- Catalog count is now 100 distinct keys / 58 writes; ActionsToolProvider is 32 definitions (29 reads / 3 writes).


## Financial Account approved lifecycle

- Commits `a627445b37238791b51505b55c6559f4ac1253b9`, `5a8aed2b3e8c933290e9b4c47091f8076aa28ce4`, `40b5c7c17d2960db97338cb958527e036aa49f65` add optional revision guards to UpdateFinancialAccount and SetFinancialAccountStatus.
- Commit `031e875d3c9e23e84f2154926c3c69fb63cc2b91` adds approved `finance.account.create`, `finance.account.update` and `finance.account.status.set` tools using the existing action lifecycle and domain services.
- Commits `3b62caecea8f10b16c06e6090bb4eae98b4a4f6b`, `dd453ab58eac6d18863d713722b0a6af22eb9895`, `e472e111bce9a571ffbc9b118df6c7f010623d6a`, `d003757f3808947ea8dbf6adfacf9504530d2f56`, `1135669e422397606fa01fc85ff086953a86c904` add stable account revision fingerprints and schema integration.
- Commit `1169d6842bdb4f89492edcaad2ccafcb5b859e80` adds end-to-end lifecycle tests; `95213ec45f274db473424d635b4c8c4d86b13a7c` updates them to stable fingerprints. `FinancialAccountDirectoryReadToolTest` also asserts the revision token.
- No account hard-delete tool is exposed. Update preserves institution/reference fields internally and rejects stale revisions; domain service blocks type/currency/branch changes after ledger activity.
- Historical count at the financial-account tranche was 103 keys / 61 writes before the three budget tools were added.


## Workspace Budget lifecycle

- Commit `c6fbcfebf5a72fdcaf6cbc916cd580efa8c1c018` registers `finance.categories.read`, `finance.budget.create` and `finance.budget.status.set` with ActionToolProvider; domain-backed preview/execute methods were completed in `9b83e4e5dc9ab3eca55e4d10c9f9ffe696703234`.
- Budget creation revalidates exact decimal amount, active expense category, currency, dates, branch scope and overlapping active budget both during preview and in CreateFinancialBudget. Activation repeats overlap checks through SetFinancialBudgetStatus. All writes require finance.manage, explicit approval, idempotency and audit.
- Commit `3a5c151233de5efe7ace8ca8df676d92f7bf2187` adds FinancialBudgetActionLifecycleTest; `b30f838aef155b9b069d391e0be6e9a9e2eb34b5` normalizes test class references. No tests have run yet.
- Historical estimate of 106/63 was corrected after reconciling actual provider definitions: current source-level catalog is 103 keys / 62 writes; ActionsToolProvider is 37 definitions (29 reads / 8 writes).


## Corrected exact provider counts and CI syntax issue

- Recounted all registered provider definitions directly from the source. Current catalog: **103 distinct keys / 62 executable writes**. ActionsToolProvider 37 (29 reads / 8 writes); SharedOperations 22 writes; VerticalOperationsAction 20 writes; ProjectAccounting 3 writes (project.create is the additional project key in ActionsToolProvider); Manufacturing 4 writes; LoyaltyAction 4 writes; PayrollAction 2 (1 read / 1 write); PersonalFinanceRead 1; PersonalFinancePageRead 6; VerticalOperationsRead 1 generic read; LoyaltyRead 1; Forms 1; Navigation 1.
- CI run `50207700191` and MySQL run `50207700116` checked out `b30f838aef155b9b069d391e0be6e9a9e2eb34b5` and failed before tests executed because generated test files contained doubled PHP namespace separators (`tests/Feature/Ai/Actions/BranchTransferReadToolTest.php:3`). This was a test-source syntax issue, not a domain assertion failure.
- Corrected namespace/import escaping across all seven added/modified action test files in commits `b8f8b83dc791ed08e8574c267ae7ef31f643573e`, `c841e7fa6a221dc5ac7a1a91f01a68e32e46678f`, `748f3e9db228b44cc640f274e6e21f7eea8c792b`, `2ed5b8209688c228604aa94b6e9b06e79e5dab2d`, `a01c701b616331804da843641afe3bd4ade360e9`, `f7ede5caabc6d05c924735c483cb481d3a1d77a4` and `e9664c1984a88011a1ec2b83e8e1c6991c5fd6c0`. A fresh full verification is still pending.


## Financial category creation

- Commit `e1f19036f5791134d44294251c4a7114162ae871` expands finance.categories.read to active income/expense categories and adds approval-gated `finance.category.create` using CreateFinancialCategory. The service rechecks workspace-wide finance authorization, duplicate names, chart-of-accounts synchronization and audit.
- Commit `b9d002853d95d5ac21ca26a22fe66e82bb934d95` adds approval and read-back regression coverage to FinancialBudgetActionLifecycleTest. Tests remain pending final verification.
- Catalog count is now 104 distinct source-level keys / 63 writes; ActionsToolProvider is 38 definitions (29 reads / 9 writes).


## Restaurant dining-table lifecycle

- Commit `d6d8837194e7dd911ea496ff099b1198f88cb0b0` adds `restaurant.dining_table.update` and `restaurant.dining_table.transition` with branch-scoped preview, revision checks and existing RestaurantService execution. Commit `2b64237575ad07ba5f78b8f497f22bf806fda9f2` corrects preview/result labels; `9e6dd1036ec1c08ad945d96f76c0a15c59acac20` adds the DB facade import.
- Commit `4d11ca378a4497b81f41d4159ba797d19c6fec79` adds end-to-end approval tests for update and out_of_service transition. No tests have run yet.
- Catalog count is now 106 distinct source-level keys / 65 writes; VerticalOperationsActionToolProvider is 22 writes.


## Gaming station lifecycle

- Commit `6ca41ec58c95998057d5dde5a35af3009396aa18` adds `gaming.station.update` and `gaming.station.transition` with expected-revision and active-session/reservation/waitlist safeguards.
- Commit `904761af73625d81e43991b1a606f834a1da6476` adds approved update/status lifecycle coverage in VerticalOperationsActionToolProviderTest. Tests remain pending.
- Catalog count is now 108 distinct source-level keys / 67 writes; VerticalOperationsActionToolProvider is 24 approved writes.

## Latest exact-head checkpoint — 2026-12-18

- Feature HEAD: 7a8f79fa2a4420678f26bdfcc75ea73c42120e9e; development be814f8f9654555beff6e98c1fbcca921deab261; main 0339f608ea3055254128e7008210a1311838a14d unchanged by this mission.
- PR #166 remains open Draft/unmerged; compare 588 ahead / 432 behind, diverged. No merge/rebase/cherry-pick.
- Catalog: 108 keys / 67 writes; 131 pages inventoried. Recent approved writes cover financial accounts/categories/budgets, Restaurant dining tables and Gaming stations; model-only selector IDs are available through vertical.records.read.
- Exact-head CI: tests 50209515570 pending, MySQL 50209515536 pending, security 50209515597 pending. Browser validation 50209511393 is running on prior SHA 68cd46432ccc76b6fa6fc49e605d9af37df3342f. Prior syntax-only CI failures caused by doubled namespace separators were corrected; do not mark tests green until fresh runs finish.
- Outstanding: exact-head CI logs, full SQLite/MySQL, frontend build/contracts, PHP syntax/static, browser validation, local WAMP smoke test, and final security regression. Keep PR Draft and do not merge.

## Latest handoff — 2026-12-18

- Feature branch `feature/flame-full-application-intelligence`, HEAD `e75240daddf821ed39c687ee0b7e9069f8e31b8a` before this checkpoint commit.
- development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d`. PR #166 open Draft/unmerged. Compare 603 ahead / 436 behind, diverged; merge base is main. No merge/rebase/cherry-pick.
- Catalog 110 keys / 69 writes; 131 route pages + one shared Payroll components module.
- Added restaurant modifier group and modifier creation through approval lifecycle; added read-only internal selectors and PromptComposer handoff guidance. Feature test added for approval, mutation timing, selectors, currency and replay.
- Exact-head CI on e75240d: tests 50211149508 pending; MySQL 50211149244 in progress; browser 50211149254 in progress; security 50211149249 pending. Tests are not yet final and must not be reported as passing.
- Latest touched files: VerticalOperationsActionToolProvider.php, VerticalOperationsReadToolProvider.php, PromptComposer.php, VerticalOperationsActionToolProviderTest.php, ACTION_CATALOG.md, OPERATION_COVERAGE_MATRIX.md, PAGE_CAPABILITY_INVENTORY.md and checkpoints.
- Continue page-by-page operation reconciliation and safe domain-specific integrations. Final full test matrix is reserved for the end. Local WAMP smoke test is still outstanding. Do not merge PR.

## Latest exact feature handoff — 2026-12-18

- Feature HEAD `2779335788d80dac2fed941260c8e7190e8f300d`; development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged.
- PR #166 remains open Draft/unmerged. Compare: 613 ahead / 436 behind, diverged; merge base is main. Do not merge/rebase/cherry-pick.
- Catalog: 111 tool keys / 70 writes; vertical action provider: 27 writes; page inventory: 131 route pages + one shared Payroll module.
- Restaurant modifier create and reversible status transitions added; read-only selectors and PromptComposer guidance added. Feature tests added but not yet run.
- Exact-head CI: tests `50211390400` pending; MySQL `50211390481` pending; browser validation `50211390458` queued. Older runs cancelled due newer commits; no final verification.
- Continue page/domain audit. Final full test matrix remains deferred until all development is complete. Keep PR Draft.

## Latest handoff — 2026-12-18

- Feature branch `feature/flame-full-application-intelligence`, latest code HEAD `5c24dad2cae5d06bf241fd1f7effb494018e98e7` before checkpoint commits.
- development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged. PR #166 open Draft/unmerged. Compare 626 ahead / 436 behind, diverged; merge base main. No merge/rebase/cherry-pick.
- Catalog 113 keys / 72 writes; VerticalOperationsActionToolProvider 29 writes; inventory 131 route pages plus one shared Payroll module.
- Added branch-scoped Gaming tariff update and reversible active/inactive status tools, model-only catalog selector/revision/branch_id, management-only inactive reads, PromptComposer guidance and feature lifecycle test.
- Exact-head CI for 07716075: tests 50211726370 pending, MySQL 50211726403 queued, security 50211726442 queued; browser run 50211668957 in progress on prior SHA 325c68b. Do not treat these as final results.
- Continue page/domain audit; final complete test matrix is reserved for end of development. Keep PR Draft.

## Latest handoff — 2026-12-18

- Feature HEAD `d536b1f307973e70110fdc902200ce9fbe5ad0ee`; development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged.
- PR #166 open Draft/unmerged. Compare 676 ahead / 436 behind, diverged; merge base main. No merge/rebase/cherry-pick.
- Catalog: 120 distinct tool keys / 75 writes; VerticalOperationsActionToolProvider: 32 writes; page inventory 131 route pages + shared Payroll module.
- Recent additions: Restaurant menu state and modifier attachment, kitchen order progression; Gaming branch tariff update/status, aggregate reports read, reservation confirmation with compatible station assignment. Tests added but not executed yet.
- Exact-head CI: tests `50213115792` pending; browser `50213115734` in progress; security `50213115823` in progress; MySQL `50213115721` in progress. Not final verification.
- Continue page/domain audit; final complete test matrix at the end. Keep PR Draft.

## Latest handoff — 2026-12-18

- Feature HEAD `49f08ea7065ccef90f6a44f4589e400fc212ca9f`; development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged.
- PR #166 open Draft/unmerged. Compare 705 ahead / 436 behind, diverged; merge base main. No merge/rebase/cherry-pick.
- Catalog 124 keys / 79 writes; VerticalOperationsActionToolProvider 36 writes; page inventory 131 route pages + shared Payroll module.
- Recent features: Hospitality housekeeping assignment by exact branch staff name; Gaming waitlist ready/assign, reservation confirm/arrive, aggregate reports, branch tariff lifecycle; Restaurant menu state/modifier attachment/kitchen progression. Tests added, not run as final verification.
- Exact-head CI: tests `50213802438` pending; MySQL `50213802501` queued; browser `50213802485` in progress; security `50213802450` pending.
- Continue page/domain audit; run complete final matrix only after development is complete. Keep PR Draft.

## Latest handoff — 2026-12-18

- Feature HEAD `88b820d8f5d0fa37945f65d5ed49ac9b1b524515`; development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged.
- PR #166 open Draft/unmerged. Compare 710 ahead / 436 behind, diverged; merge base main.
- Catalog 124 keys / 79 writes; VerticalOperationsActionToolProvider 36 writes; 131 route pages + shared Payroll module.
- New housekeeping task assignment action uses exact unique active branch staff name, resolves IDs server-side, and requires approval. Test added.
- Exact-head CI: tests `50213929548` pending; MySQL `50213929428` queued; browser `50213929436` in progress; security `50213929459` in progress. Prior security success was on older SHA only.
- Continue final audit and then full test matrix; keep PR Draft.

## Latest verification handoff — 2026-12-18

- Feature HEAD `e5b4419689a9500977eab5d3fe3ddd3da907cd34`; development `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; main `0339f608ea3055254128e7008210a1311838a14d` unchanged.
- PR #166 remains open Draft/unmerged. No merge/rebase/cherry-pick.
- Catalog 124 keys / 79 writes; 36 VerticalOperationsActionToolProvider writes.
- Prior SQLite run `50213929548` failed at PHP parse stage from duplicated schema text; input schema has been rebuilt and stray tail removed. Do not mark as passing yet.
- Exact-head runs: tests `50214639980` pending; MySQL `50214639977` in progress; browser `50214640004` in progress; security `50214639966` queued.
- Continue verification and repair; final declaration only after all required checks pass.


## Flame continuation and verification repair — 2026-12-18

- Working branch: `feature/flame-full-application-intelligence`. Latest feature HEAD at this checkpoint entry: `dcdc40b238478d7c8e12a9bc299e185ce10991c4`.
- Protected refs rechecked: `development` = `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main` = `0339f608ea3055254128e7008210a1311838a14d` (unchanged). PR #166 remains open, Draft, unmerged, target `development`. Never merge/rebase/cherry-pick or write to development/main without explicit owner approval.
- Feature vs development remains diverged: 733 commits ahead / 436 behind; merge base `0339f608ea3055254128e7008210a1311838a14d`. Do not treat this branch as merge-ready.
- Verified inventory: 131 route/page modules are mapped to route/controller/operation families; this is not full service-level coverage or AI enablement for every operation. Action catalog is 123 model-facing keys, 78 approval-gated business writes, 35 vertical write definitions, plus one temporary form-draft capability (not a business write). Per-user tools remain filtered by profile, tenant, branch and permission.
- Latest code fix: `hospitality.rate.create` had a registered action but no matching input schema, which caused the vertical write catalog construction to fail. The schema was restored and a regression test added to validate that every registered vertical write has a strict object schema, disallows extra properties and declares required/properties fields.
- Latest execution fix: `VerticalOperationsActionToolProvider::execute()` now retains the trusted Tenant object when destructuring workspace scope. This fixes three execution paths that referenced Tenant while creating approved previews/results (housekeeping assignment, modifier-group attachment and branch tariff status). No authorization gates were relaxed.
- Latest test corrections: Gaming waitlist transition fixtures now include the required expected status and only schema-allowed fields; gaming read test accounts for the separately permission-gated aggregate report; branch-transfer fixture explicitly creates its branch; Restaurant dining-table event test distinguishes `dining_table_updated` from `dining_table` events.
- Changed files in this tranche: `app/Ai/Actions/Providers/VerticalOperationsActionToolProvider.php`; `tests/Feature/Ai/Actions/VerticalOperationsActionToolProviderTest.php`; `tests/Feature/Ai/Actions/VerticalOperationsReadToolTest.php`; `tests/Feature/Ai/Actions/BranchTransferReadToolTest.php`; `docs/flame/ACTION_CATALOG.md`; `docs/flame/OPERATION_COVERAGE_MATRIX.md`; `docs/flame/PAGE_CAPABILITY_INVENTORY.md`; Flame checkpoints.
- Prior exact-head full SQLite run `50215495893` on code SHA `96a65bce94cdf0ee1797e1ac5a71ed9ce09bbe5a` completed failed: 1,308 tests, 11,842 assertions, 7 errors, 2 failures and 13 skipped. Failures identified: dropped Tenant context in execution; required expected-status mismatch for gaming waitlist; missing branch in branch-transfer fixture; outdated gaming tool count; event type count expectation. These have been addressed in the current branch; revalidation is running.
- Current full tests run `50216330720` on exact code/test SHA `dcdc40b238478d7c8e12a9bc299e185ce10991c4`: in progress (quality job; PHPUnit stage not yet reported at checkpoint time).
- Current MySQL run `50216330754` on the same SHA: in progress. Container setup, PHP installation and MySQL 8.4 migrations completed; full Laravel suite is running; migration rollback/reapply remains after suite.
- Current dependency security audit `50216330736` on the same SHA: **success**.
- Browser workflow `50216316629` is running on code SHA `9227ada3bc11b06b8b64c99b71d18737cb87a7b9`. A source comparison confirms there are no `app/` changes between that SHA and current code/test SHA `dcdc40b...`; only the three test files changed afterward. Browser/Vite and Laravel fixture setup completed; browser/accessibility tests are running. Record its result separately from exact-commit CI.
- No exact-HEAD full test or MySQL result is green yet. Browser, security and static/build signals must not be conflated. Local WAMP smoke test remains outstanding.
- Remaining work: finish exact-SHA SQLite tests, MySQL 8.4 full suite and migration rollback/reapply; inspect and repair any real failures; verify PHP/static/frontend contracts and browser/API lifecycle; continue service-level coverage across the 131-page inventory; export a runtime `php artisan route:list` inventory; then perform the final validation matrix. Keep payments/settlement, hotel check-in/out/refunds, gaming session lifecycle, cancellation/no-show, external effects, credentials/security, public publishing, payroll/HR-sensitive data, bulk operations and hard-delete under human/domain-specific gates. No generic SQL/shell or unrestricted CRUD action.
- Next action: inspect run `50216330720` and `50216330754` until completion; correct any failing test or domain issue and rerun against the new exact head. Then continue the next bounded domain-coverage tranche. PR #166 stays Draft/unmerged.


## Verification update — 2026-12-18 (run 50216958123)

- Tested source/test SHA: `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`.
- Full SQLite PHPUnit suite: **success** (all 1,308 tests completed without the two previous waitlist fixture errors). SQLite purchase-receipt integrity tests: **success**. SQLite workflow regression suite is still running; migration rollback/reapply, static quality, OpenAPI lint, frontend contract/build and loyalty regression remain pending at this checkpoint timestamp.
- Security dependency audit run `50216958062`: **success** on the same SHA.
- MySQL 8.4 run `50216958125`: setup and application install succeeded; migrations and complete Laravel suite are in progress. No MySQL pass is claimed yet.
- Browser/accessibility/API/action/form lifecycle run `50216316629`: **success** on code SHA `9227ada3bc11b06b8b64c99b71d18737cb87a7b9`; diff comparison confirms no `app/` code changes between that and `eafd1105...`, only test-file changes.
- The two SQLite errors from prior run `50216330720` were fixed in commit `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`: the generic catalog-preview test no longer uses a fabricated gaming waitlist ID; the foreign-branch gaming waitlist test now expects rejection during preview, where the provider correctly verifies branch/revision/status before persisting a preview. The service guard was not relaxed.
- Next: wait for all remaining exact run `50216958123` steps and MySQL run `50216958125`; fix any actual failures and rerun. Branch remains not merge-ready until all required validation and gap work are completed.


## Static-format repair and new exact-head CI — 2026-12-18

- Run `50216958123` on SHA `eafd110551a57b89a548a5e8afd9c6f4d4bc3fe2`: full SQLite PHPUnit suite **success**; receipt integrity and workflow regression suite **success**; SQLite migration rollback/reapply **success**. The job then failed at changed-file Pint because the latest test file needed ordered imports, Carbon/provider aliases and method spacing. The failure was formatting-only; frontend/static checks after that step did not run.
- Formatting was corrected in commit `98ee06cd1007d663e4c8df0c0e3e8be629b67cbd` (same test logic, imports/aliases and spacing only).
- New exact-head CI on `98ee06cd1007d663e4c8df0c0e3e8be629b67cbd`: tests run `50217376219` in progress; security run `50217376105` queued; MySQL 8.4 run `50217376216` pending. Prior security run `50216958062` on eafd was successful.
- MySQL run `50216958125` for eafd had reached the full Laravel suite; it is superseded by the exact-head 98ee run and is not final validation.
- The 131-page inventory and 123-key catalog are documented; all 131 routes/page modules are mapped to route/controller/operation families but many are partial, human-only or not yet service-tested. Personal Finance private writes remain unavailable: current private-scope tools are read-only; any write support needs a distinct owner-scoped approval lifecycle and must not weaken workspace permission guards. Ledger postings/reversals remain human-controlled.
- Next: verify current Pint pass, SQLite migrations/frontend checks, new MySQL 8.4 suite and final browser/API validation on unchanged app source; then continue service-level coverage with the next low-risk domain tranche. No merge.


## Store variant lifecycle tranche — 2026-12-18

- Code revision under test: `9e7e320810cf2646363cd70a3097b2b7faf6b35d`. Documentation-only follow-up commits advanced branch HEAD to `d756a0711782de34ce05c6f2d938a6ae12d6c425`; they do not change app/test source. Latest branch HEAD and the PR head were rechecked.
- Added three approval-gated Store tools in `ActionsToolProvider`: `store.variant.create`, `store.variant.update`, and `store.variant.status.set`. They delegate to existing `StoreCatalogExtensionService` methods and are gated by `operations.manage`, active `commercial.retail` profile, current Tenant/Workspace context, preview, explicit approval, server-derived idempotency and expected revision for update/status.
- Creation requires an active base product and relies on server-generated SKU. Update changes only variant name/barcode/bounded attributes and preserves domain rules for operational history. Status is reversible active/inactive. Output is allowlisted to variant identity, SKU/barcode, attributes, status and revision; no stock balances, movements, price lists, finance data or hard delete.
- Added regression test `tests/Feature/Ai/Actions/StoreVariantActionToolTest.php`: preview non-mutation, create/approve/execute/replay, update with revision, reversible status transition and replay, output minimization, no delete tool, and non-member denial.
- Added database safeguard to ensure parent-name + variant-label does not exceed the 180-character persisted name limit; the provider validates during preview and domain service rechecks during execution.
- Docs updated: `docs/flame/ACTION_CATALOG.md`, `docs/flame/OPERATION_COVERAGE_MATRIX.md`, `docs/flame/PAGE_CAPABILITY_INVENTORY.md`, `docs/flame/ROUTE_CATALOG.md`. Current source inventory is 126 model-facing keys, 81 approval-gated business writes, 41 core Workspace tools (29 read / 12 write), 35 vertical write tools; one form draft remains non-business.
- CI for tested code SHA `9e7e320...`: browser/API workflow `50218881347` **success**; security audit `50218881355` **success**. SQLite workflow `50218881305`: full PHPUnit **success**, purchase-receipt integrity **success**, workflow regression **in progress**; migration rollback/reapply and frontend/static/OpenAPI/build steps pending. MySQL 8.4 workflow `50218881366`: setup and migrations **success**, complete Laravel suite **in progress**, rollback/reapply pending. Do not mark the new Store tranche fully verified until both workflows finish.
- Previous pre-Store baseline code SHA `fb641d97527c0f5ec456ad01b9d90b652ec92653` was green for SQLite, frontend/static/TypeScript/OpenAPI, browser/API and security; MySQL 8.4 validated the matching PHP code revision `98ee06cd...` (the subsequent fb641 delta was only TypeScript interface typing).
- Protected branch checks: `development` remains `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged, base `development`. Never merge without explicit permission.
- Remaining gaps: all 131 page modules are mapped to route/controller/operation families but many are not service-level covered or AI-enabled; personal finance writes remain unavailable pending a separate owner-scoped lifecycle; Store order/customer full details, pricing, reservations, POS settlement and financial operations stay restricted. Runtime route:list export and final exact-head validation remain outstanding.
- Next: finish run `50218881305` and MySQL run `50218881366`; fix any actual failures and repeat exact-head CI. Then continue the next bounded module tranche with service-level authorization/privacy/revision/idempotency tests. Do not merge.


## Store profile discovery guard and exact-head rerun — 2026-12-18

- Latest code commit: `0328bdb8316baf70e33794f1ac34082f3ecb23de`. Documentation follow-up commits after that code commit: `9c9c455907bc198dac355f95e55555b1bc1f4dc6` (Action Catalog), `f27c1e0096d6289f782e7f903762615714770d25` (Operation Matrix), `07beb8bb1c344c9875952d80e35e74dca0a03aff` (Page Inventory), `a12071dce9eabc1d40679f3835127e41da08f6c6` (Route Catalog).
- Added contextual profile filter to `ActionsToolProvider::definitions($trustedContext)`: all nine Store-specific tools (catalog, inventory, order reads, reference data, variants and variant writes) are removed from the model's available tool list unless `WorkspaceProfileAccess::assertSupportsModule($workspace, 'store')` succeeds for the active Workspace + Tenant + subscription. The same guard still remains on preview and execute; permissions and domain methods are unchanged. This avoids advertising irrelevant Store tools to non-Store profiles.
- Added `test_store_variant_tools_are_hidden_from_non_store_workspace_profiles` using `commercial.restaurant`, and retained the non-member denial test. An extra unrelated positive tool assertion was deliberately removed to keep the regression focused on Store visibility.
- Store variant actions remain: create under active parent with server-generated SKU; update name/barcode/bounded attributes with revision; reversible active/inactive status with revision. Each operation uses `operations.manage`, Store profile, non-mutating preview, explicit approval, server-derived idempotency, domain audit. No hard-delete, balance, movement, price-list or finance output.
- Changed files in current Store tranche: `app/Ai/Actions/Providers/ActionsToolProvider.php`; `app/Services/Operations/StoreCatalogExtensionService.php`; `tests/Feature/Ai/Actions/StoreVariantActionToolTest.php`; docs `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md`, `ROUTE_CATALOG.md`; plus the three checkpoint files.
- CI for Store PHP/test source SHA `9e7e320810cf2646363cd70a3097b2b7faf6b35d`: full SQLite PHPUnit, receipt integrity and workflow regression passed but the job failed at Pint formatting on `ActionsToolProvider.php`; corrected import order/DocBlocks and formatting in `f6c37a3f61290de86ff64ddd3bf5e60cffe5f1c8`. MySQL 8.4 run `50218881366`, browser/API run `50218881347`, and dependency security run `50218881355` all succeeded on the prior Store code revision.
- Profile filter code commit `67db33f6ff444efebdeef352d64c0f9801a3681a`; profile regression tests `c0ea72a61017e3bf51d9c28280463708374c5523` and `291ab0d544780f6e93387a4e54f035324f2d0969`; Store allowlist formatting commit `0328bdb8316baf70e33794f1ac34082f3ecb23de`.
- Fresh exact-code-head CI for `0328bdb...`: tests `50220214697`, MySQL 8.4 `50220214734`, browser validation `50220214732`, dependency security `50220214793`. All were queued/pending at the most recent poll; no green claim is made for this exact head yet. Earlier tests `50220081297` and MySQL `50220081302` for pre-format-filter commit `291ab0d...` were still in progress at last poll; security `50220081289` succeeded. Browser run `50220056337` for source commit `67db33f...` was still running. Continue polling the newest exact-head CI and inspect failure logs before changes.
- Source inventory after Store tranche: 126 distinct model-facing keys, 81 approval-gated business writes, 41 core Workspace tools (29 read / 12 write), 35 profile-scoped vertical write tools; one form-draft capability is not a business write. All 131 pages are mapped to route/controller/operation families, but this is not complete service-level test coverage or AI enablement for every operation.
- Protected branch refs last checked: `development` = `4bb10a64bf0262c091bcb477b8d28c4e64fc623c`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. PR #166 is OPEN / Draft / unmerged, target `development`. Never merge without explicit permission.
- Next: confirm Pint and `StoreVariantActionToolTest` on exact SHA `0328bdb...`; wait for full SQLite and MySQL 8.4 suites, migration rollback/reapply, frontend/type checks, browser/API and security. Fix any actual failure and rerun. Then continue the next bounded module capability tranche. Personal Finance private writes, settlement, destructive operations, external side effects, customer PII and sensitive security/HR actions remain restricted pending dedicated authorization and audit designs.


## Flame continuation — Decimal-safe finalized payroll report — 2026-12-18

- Working branch: \`feature/flame-full-application-intelligence\`; baseline HEAD before this tranche: \`11a9345f46669e1515836519a705255f598c3809\`.
- Added read-only \`workspace.payroll.finalized.report.read\` under \`payroll.compensation.view\`. It reuses the existing report-page query and Decimal-safe aggregation; it does not introduce a second calculation path.
- Reads only issued payslips in locked payroll runs and locked periods, incorporates posted correction lines, groups by workspace/branch/cost center, keeps currency totals separate, and accepts a maximum of 93 calendar days inclusive.
- Output is capped at 100 grouped rows and 20 currency totals. Employee names/rows, dimension and database IDs, slip line details, correction reasons, calculation snapshots and journal links are excluded. PayrollAuthorization rechecks the active Tenant/Workspace and branch scope.
- Added regression coverage for exact Decimal addition, two currencies, branch-only report visibility and internal-identifier minimization. Added PromptComposer guidance and updated the Action Catalog, operation matrix and page inventory.
- Exact-head validation on baseline \`11a9345f...\`: SQLite full PHPUnit, purchase receipt integrity, workflow regression and migration rollback/reapply passed; MySQL 8.4 full suite and migration rollback/reapply passed; Assistant 4 browser/accessibility, browser-to-Laravel API and action/form approval lifecycle passed; Security Audit passed. \`composer ci:check:static\` alone failed on an import-order issue in \`ProjectAccountingService.php\`; that formatter-only issue is corrected in this tranche. Frontend contract/build and separate Loyalty tests were skipped after the static step failed; live inference/load testing remained skipped by environment gates.
- New exact-head CI must run after this commit. No local PHP/PHPUnit run is claimed.
- Changed files: Payroll report controller/provider, PromptComposer, Payroll provider and prompt regression tests, Action Catalog, operation matrix, page inventory, and ProjectAccountingService import formatting; this checkpoint is appended to the repo and Flame handoff files.
- Next: verify all exact-head checks; then continue remaining dashboard and page-level capability gaps. Human approval remains mandatory for payroll calculation, approval, posting, disbursement, corrections, contract lifecycle, and external/legal side effects.
- Branch safety: keep \`main\` and \`development\` untouched; PR #166 remains OPEN / Draft / unmerged. This continuation is not merge authorization.



## Flame exact-head CI review — 2026-12-18

- Tested code commit: \`028c86b897a85d4edcb6130e6daa68dd034299e2\` on \`feature/flame-full-application-intelligence\`.
- SQLite full PHPUnit suite, SQLite purchase receipt integrity, workflow regression and migration rollback/reapply all passed. Frontend dependencies and Wayfinder generation passed.
- Assistant 4 browser/accessibility, browser-to-Laravel API, and action/form approval lifecycle passed.
- Composer/npm dependency security audit passed.
- MySQL 8.4 schema migrations passed; the complete MySQL Laravel suite and MySQL rollback/reapply were still running/pending at the last check. Do not mark the MySQL suite green until the workflow reports success.
- Static quality gate failed only on formatting in \`PayrollActionToolProvider.php\` and \`WorkspacePayrollReportController.php\`: PHPDoc spacing, string concatenation spacing, import order, and redundant blank lines. No application/test failure was reported by that step. A formatting-only correction is prepared on the same feature branch; exact-head static validation must be rerun.
- Since static quality failed, OpenAPI lint, frontend contract tests, frontend build and Loyalty regression stages were skipped. Live Qwen/Piper/Whisper and gated authenticated AI load tests remained environment-gated/skipped.
- Current code SHA under review: \`028c86b897a85d4edcb6130e6daa68dd034299e2\`. Next: commit formatting correction using an expected-HEAD lease, rerun exact-head validation, then continue adding finance-authorized project portfolio metrics.
- \`main\` and \`development\` were not changed. PR #166 remains OPEN / Draft / unmerged; no merge authorization has been granted.



## Flame latest CI correction — 2026-12-18

- Formatting-only commit \`e7152b464b17a17679a87abb70585ef09ea10b14\` fixed all reported style issues except one import-order difference in \`WorkspacePayrollReportController.php\`: Pint requires \`User\` before \`Workspace\`. This is corrected in the immediately following feature-branch commit.
- On \`e7152b4\`, exact-head SQLite full PHPUnit, purchase receipt integrity, workflow regression and SQLite migration rollback/reapply passed. Assistant 4 browser/accessibility, browser-to-Laravel API and action/form lifecycle passed. Composer/npm security audits passed.
- Static quality reported exactly one remaining style issue (the import order above). Frontend contract/build steps were skipped because the static gate failed.
- MySQL 8.4 migrations passed on the earlier code commit; the latest exact-head MySQL suite remains in progress and its final outcome must be checked before declaring MySQL green.
- Next: verify static on the import-order correction and finish exact-head MySQL/browser runs; then continue finance-gated project portfolio dashboard metrics.
- \`main\` unchanged; \`development\` is not being edited; PR #166 stays open/draft/unmerged.



## Resume update — exact code-head verification and continuation — 2026-12-19

- Current work branch: `feature/flame-full-application-intelligence`.
- Branch HEAD before this checkpoint update: `22e14ef1eed471e958eff1f6e247d0bd9a99a025` (documentation reconciliation after code commit `6fa801959a596b388b82e60d5297519e43f68467`).
- Exact code-head CI for `6fa801959a596b388b82e60d5297519e43f68467`: Tests `50449967444` **success**; MySQL 8.4 `50449967494` **success**; browser/API validation `50449967496` **success**; security audit `50449967491` **success**. These results validate that exact code SHA, not later code changes (there are no later code changes recorded at this checkpoint).
- Latest protected refs read directly: `development` = `0c2484fb40fef359d19cd140d3d295929734a107`; `main` = `0339f608ea3055254128e7008210a1311838a14d`. Main remains unchanged from its prior observed SHA.
- Feature branch and development remain diverged from merge base `0339f608ea3055254128e7008210a1311838a14d`; comparison reports 1,136 commits ahead and 847 behind. PR #166 remains OPEN / Draft / unmerged, with base `development` still pointing at the older merge-base snapshot. Do not merge, rebase, cherry-pick, force-push, or retarget without explicit owner direction; no protected branch was modified.
- Verified current inventory: 126 model-facing tool keys, 81 approval-gated business writes, 41 core Workspace tools (29 read / 12 write), 35 profile-scoped vertical write definitions, and 131 mapped React page modules. These are inventory counts, not a 100% page-operation completion claim.
- Implemented and documented through this code head: Workspace/branch-scoped reads and approval-gated configuration/operations across Workspace, Store, Restaurant, Gaming, Hospitality, Manufacturing, Projects, Payroll, Loyalty and private Personal Finance; persisted sequential workflow preparation/execution with per-step approvals; privacy-minimized reports and status summaries.
- Remaining implementation/acceptance gaps: service-level reconciliation for every operation in all 131 pages; runtime `php artisan route:list` export; additional safe page-level reads/configuration writes where a real domain service and regression test justify them; owner-scoped Personal Finance write lifecycle (must remain unavailable until independently designed); final local WAMP acceptance by the owner. Payments, refunds, settlement, ledger posting/reversal, payroll-sensitive actions, credentials/security changes, destructive actions and irreversible external effects remain human-controlled unless a separate high-risk authorization design is approved.
- Next: continue the page-operation audit from the existing inventories, choose the next bounded low-risk capability, implement through the existing domain service and permission/scope checks, add tenant/branch/privacy/revision/idempotency regressions, reconcile all three inventories, then run exact-head CI again. Preserve PR Draft/unmerged and both protected branches.


## Workspace settings read capability — 2026-12-19

- Added `workspace.settings.summary.read` in `WorkspaceSettingsReadToolProvider`, registered through `ActionsServiceProvider`.
- The reader is available only in a trusted active business Workspace conversation and rechecks Tenant/Workspace identity plus `WorkspaceAuthorization::assertCanManage` (`workspace.manage`) on preview.
- Output is limited to Workspace display name, slug, type and owner-only `can_archive`. Organization legal/tax identifiers, contacts, addresses, billing data and internal IDs are excluded. No rename/archive/restore execution path is exposed.
- Added `WorkspaceSettingsReadToolTest`: owner success and output minimization; ordinary Workspace member cannot discover or read it; mismatched active Workspace context fails closed.
- Updated `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md` and PromptComposer guidance. The page inventory now separates Organization editing (human-only) from the Workspace settings read.
- Source/test commits: provider `ce39c552d03f1819d08711e5cec899138ad5aeca`; test `b571387ed5f72e8c2e60bc5b8b406c8f074fa941` with explicit active-context pin `b571387ed5f72e8c2e60bc5b8b406c8f074fa941`; ActionsServiceProvider registration `178224a2961e54ceb2c9b92206d8fcef5b9fdc09`; final test naming and PromptComposer/doc reconciliation culminate at branch HEAD `a151803d0f1ee2942f29610d6afedfda9d993a71`.
- Exact-head CI for `a151803d0f1ee2942f29610d6afedfda9d993a71` was queued/in progress at checkpoint time: Tests `50477786825`, MySQL 8.4 `50477786797`, Security Audit `50477786794`, Browser/API `50477786789`. No pass is claimed until all report completion on this exact SHA.
- Latest protected refs: `development` `ed8c1e52d4dffffed4293c93ff3bad62ffa79143`; `main` `0339f608ea3055254128e7008210a1311838a14d`. PR #166 remains OPEN / Draft / unmerged; the feature branch remains diverged from `development`. No protected branch was changed.
- Count reconciliation issue remains: existing catalog, operation matrix, page inventory and previous checkpoint contain inconsistent historical source-key totals. Do not report a new aggregate count until counts are regenerated from all currently registered providers.
- Next: inspect exact-head CI and fix only evidence-backed failures; reconcile provider key/write counts and the remaining workspace/settings page operations; continue the next bounded safe capability with service-level authorization and regressions. Local WAMP acceptance remains owner-side and pending.


## Continuation checkpoint — 2026-12-19 (Workspace capabilities)

- Branch: `feature/flame-full-application-intelligence`.
- Pre-checkpoint HEAD: `083eb4d965ef45128721e0a258c1b55f204fce1e`.
- Added owner-only read capabilities for Workspace subscription status/plan comparison in `WorkspaceSubscriptionReadToolProvider`. The output is allowlisted; no payment-provider identifiers, invoices, payment history, gateway credentials or writable Workspace IDs are exposed. A regression now ensures expired subscriptions are not presented as the current plan.
- Confirmed the Workspace invitation summary was already implemented in the dedicated `WorkspaceInvitationSummaryReadToolProvider` and `ReadWorkspaceInvitationSummary` service. A duplicate registration was accidentally introduced into `ActionsToolProvider`; SQLite CI identified `Duplicate AI tool key [workspace.invitations.summary.read]`. Removed the duplicate by restoring the provider file to its exact pre-change blob. The original provider, service, test and registration remain the sole implementation.
- Added read-only `workspace.ownership.transfers.summary.read`, registered through `ActionsServiceProvider`. It is restricted to the active Workspace owner, rechecks owner membership in `ReadWorkspaceOwnershipTransferSummary`, and returns aggregate pending/accepted/declined/cancelled/expired counts plus pending transfers expiring within 24 hours. Sender/recipient identities and transfer IDs are excluded. Request/accept/decline/cancel remain human-controlled.
- Added `WorkspaceOwnershipTransferSummaryReadToolTest` covering state counts, expiry, Workspace isolation, role restrictions and field minimization.
- Updated `ACTION_CATALOG.md`, `OPERATION_COVERAGE_MATRIX.md`, `PAGE_CAPABILITY_INVENTORY.md` and PromptComposer guidance for owner-only transfer status reads.
- Previous exact-head CI: `e964f6525fe5e62c480880c88235daeb9d682b85` passed Tests, MySQL 8.4 and Security Audit; earlier browser/API run on the same code family passed. The duplicate invitation registration caused the separate SQLite run on `2078c4b3e782521c47b901b77f4b9b11d7645773` to fail; that duplicate has since been removed.
- Current pre-checkpoint head `083eb4d965ef45128721e0a258c1b55f204fce1e` CI: Tests `50483226110` pending; MySQL 8.4 `50483226175` queued; Security Audit `50483226114` in progress; Browser/API `50483226125` in progress. Do not report these as passing until the exact SHA has completed all required checks.
- Protected refs at checkpoint: `development` `8eb3cfef1866c2359fdcf68231f7536e0c01b153`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Neither was changed.
- PR #166 remains OPEN / Draft / unmerged, targeting `development`. GitHub currently reports `mergeable=false`, `mergeable_state=dirty`; compare shows the feature branch diverged substantially from `development` (1195 ahead / 910 behind at last checked comparison). Do not merge or rebase/update the PR branch without explicit permission.
- Local WAMP acceptance remains owner-side and pending.
- Next: let the new exact-head CI complete; fix only evidence-backed failures, verify the owner-transfer summary tests on SQLite/MySQL, then continue remaining safe page operations and refresh this checkpoint. Preserve the PR as Draft/unmerged and both protected refs.


## Flame continuation — Workspace subscription, invitations and ownership summaries — 2026-12-19

- Current feature branch HEAD: `9c53d6b45494aaab22b6e9b8336818ebee4d5481`. The application code tested is `083eb4d965ef45128721e0a258c1b55f204fce1e`; the later `9c53d6b` change only appends this checkpoint. No application source changed after the tested code SHA.
- Added `WorkspaceSubscriptionReadToolProvider`: `subscription.current.summary.read` and `subscription.plans.catalog.read`, Tenant-owner only in a trusted active business Workspace context. Fields are allowlisted; no payment-provider identifiers, invoice/payment history, secrets, checkout URLs or internal identifiers are exposed. A regression ensures an expired subscription is never represented as the current plan.
- Verified that `workspace.invitations.summary.read` already exists as the single registered `WorkspaceInvitationSummaryReadToolProvider` backed by `ReadWorkspaceInvitationSummary`. A duplicate definition was briefly introduced in `ActionsToolProvider`; SQLite CI identified it. The duplicate was removed by restoring `ActionsToolProvider.php` to its original blob, and the original invitation summary test was restored. Exactly one provider remains registered for the invitation summary key.
- Added `workspace.ownership.transfers.summary.read` through `WorkspaceOwnershipTransferSummaryReadToolProvider` and `ReadWorkspaceOwnershipTransferSummary`. It is restricted to the active Workspace owner and returns counts only: total, pending, accepted, declined, cancelled, expired and pending expiry within 24 hours. Party identities, emails, user IDs and transfer IDs are excluded. Request/accept/decline/cancel remain human-controlled.
- Added `WorkspaceOwnershipTransferSummaryReadToolTest`; reconciled ACTION_CATALOG, OPERATION_COVERAGE_MATRIX, PAGE_CAPABILITY_INVENTORY and PromptComposer guidance. Checkpoint also appended to this file.
- Exact application-head CI on `083eb4d965ef45128721e0a258c1b55f204fce1e` is fully green: Tests `50483226110` SUCCESS; MySQL 8.4 `50483226175` SUCCESS (migrations, complete Laravel suite, rollback/reapply); Security Audit `50483226114` SUCCESS; Browser/API `50483226125` SUCCESS (browser/accessibility, API and approval lifecycle). The SQLite run includes full PHPUnit, purchase receipt, workflow regressions, migrations, static checks, OpenAPI lint, frontend contract tests, build and Loyalty regressions.
- Last verified protected refs: `development` `8eb3cfef1866c2359fdcf68231f7536e0c01b153`; `main` `0339f608ea3055254128e7008210a1311838a14d`. Neither was modified.
- PR #166 remains OPEN / Draft / unmerged, target `development`. GitHub reports `mergeable=false`, `mergeable_state=dirty`; the PR base SHA remains `0339f608ea3055254128e7008210a1311838a14d`, behind current development. A prior compare showed the feature line substantially diverged (1195 ahead / 910 behind). Do not merge, rebase or update the base without explicit permission.
- Local WAMP acceptance remains owner-side and pending. No claim is made that the branch is merge-ready until the feature branch has been safely reconciled with current `development` and PR conflicts are resolved. No integration was performed.
- Next: continue auditing remaining page operations only for safe capabilities with existing service-level authorization and data-minimization; preserve human-controlled security, auth, finance settlement/payment, payroll-sensitive, tax/legal submission, public publishing, external and destructive operations. Reconcile source-tool counts by registered provider definitions before publishing totals. Preserve PR Draft/unmerged and both protected refs.
