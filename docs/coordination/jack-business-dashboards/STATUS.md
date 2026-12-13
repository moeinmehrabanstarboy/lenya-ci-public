# Jack — Business Dashboards Mission Status

- Mission: Unified Lenya Home and business-specific dashboards
- Assistant: Jack
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-business-dashboards-jack`
- Integration target: `development`
- Original merge base: `ad7fb51ea3d10cae8d208f21e28a356953de8ec8`
- Latest reviewed implementation snapshot: `df09e30869740dbc6c2f7a03844150cb37ee0669`; latest reviewed branch HEAD before checkpoint refresh: `983b4c3751bbb78493d0333aa04e1e752d6ef236`
- Development HEAD at review: `30ecb392fbb3384ad350b978b29e423bfb5bd5cd`
- Main HEAD at review: `e8a458e96ed9d49595469aaa0a87c5961a044729` (unchanged)
- Estimated overall mission completion: **75%**
- Implementation completion estimate: **85%**
- Final automated validation completion: **in progress**; the MySQL/SQLite assertion mismatch was corrected in `24fe277`, and exact-head CI for `983b4c3751bbb78493d0333aa04e1e752d6ef236` has been started. No final all-green result is claimed yet.
- Last reviewed: 2026-12-13 UTC
- Current feature HEAD before this checkpoint refresh: `983b4c3751bbb78493d0333aa04e1e752d6ef236`

## Completed implementation

- Established the dedicated Jack branch and recorded the owner-authorized scope in repository governance.
- Repositioned the existing `/dashboard` as `خانه Lenya`, retaining it as the workspace center.
- Added business-specific workspace-card entry routes for Gaming, Hospitality, Restaurant/Cafe, and Store.
- Added safe first-branch recovery: a business workspace with no active branches routes authorized users to branch management instead of a missing dashboard.
- Added return-to-Lenya-Home navigation to Gaming, Hospitality, Restaurant, Store, shared Operations, and operational reports.
- Added branch switching for Gaming, Hospitality, and Restaurant using only server-authorized branch choices. Store retains the shared Operations model; a separate global Store selector is intentionally not introduced until its aggregate/branch semantics are verified.
- Added vertical-aware workspace-card capabilities and read-only state handling, including branch-management roles.
- Separated Gaming daily operations, configuration, customer invoice receipt, and management-report permissions.
- Added narrow Gaming operator invoice data: only relevant total/paid/remaining amount, currency, and status are exposed; general finance references, line items, payment history, and ledger identifiers are not exposed in the operator response.
- Added a guarded operator payment path through the existing shared ledger, with branch checks, locked bill updates, idempotency, and audit events. Payment destinations fail closed unless exactly one eligible active branch account and income category exist.
- Preserved owner and authorized branch/organization manager configuration rights.
- Added/extended Gaming feature tests, Workspace permission unit tests, and Core Workspace frontend contracts.
- Since the previous checkpoint snapshot `2bd75eede7c29540ab6f82ababa6e7698d5667ec`, the Jack branch has accumulated 38 commits; the latest implementation snapshot reviewed is `8cb9c492fce5aba257abce283ca74356dc9ec67d`.

## In progress

- Source review completed for Store shared Operations entry, Hospitality and Restaurant branch access/selection, and Workspace card routing. This is a static source review only, not runtime proof.
- Store correctly uses the shared Operations `pageData` branch-scope policy: owners/admins/managers and eligible workspace-wide viewers can see all branches; branch-scoped users are restricted to active assigned branch IDs. Shared partner directories are further constrained to documents referenced by the user's branches.
- Store has no separate branch switcher by design; it uses shared Operations aggregate/scoped data semantics. Do not add a separate selector until the product explicitly defines the desired Store aggregation behavior.
- Hospitality and Restaurant each derive branch switcher options from server-side `accessibleBranches`; organization managers are limited to branches in their organization, and ordinary branch members receive assigned active branches only.
- Existing regression coverage was inventoried: Store route suite has 17 tests including tenant isolation and branch-scoped party-directory denial; Restaurant branch access has 2 tests; Hospitality reservation workflow has branch isolation coverage; branch membership lifecycle and cross-tenant isolation suites exist.
- Continue checking owner/operator parity, finance/report endpoints, and the complete diff; no new code change is justified by the source review performed so far.

## Remaining

- Complete missing backend and frontend regression tests for vertical entry, branch scoping, unauthorized finance/report endpoints, and owner workflows.
- Execute focused PHPUnit tests, the relevant full test suites, frontend contracts, TypeScript, formatter, and production build.
- Execute SQLite and MySQL 8.4 migrations/tests and rollback/reapply checks where CI infrastructure is available.
- Execute browser, responsive, keyboard/accessibility, and security validation.
- Obtain eligible exact-head GitHub Actions results, remediate any failures on this branch, and prepare an owner-review handoff.

## Validation — honest state

- Tests authored: `tests/Feature/Gaming/GamingSessionWorkflowTest.php` (17 test methods), `tests/Unit/Workspaces/WorkspacePermissionTest.php` (9 test methods), and `tests/Frontend/CoreWorkspace/core-workspace.test.mjs` (extended contract assertions).
- CI evidence on parent HEAD `df09e30869740dbc6c2f7a03844150cb37ee0669`: SQLite/full tests, quality (PHP/ESLint/TypeScript/Oxfmt/build), dependency audit, and Payment Gateway passed. MySQL 8.4 and Assistant 2's complete MySQL suite each failed on the same driver-format assertion in `GamingSessionWorkflowTest.php:996` (1 failed, 1,168 passed, 1 skipped). The assertion was corrected at `24fe277` to compare against the persisted DB value; this correction has not yet been rerun by CI.
- AI Browser Validation on parent HEAD `df09e308` also failed one Assistant 4 browser assertion (`clearly discloses externally approved API processing`; expected disclosure text count 1, got 0). The failing browser test file is unchanged between `development` and the Jack branch and is outside Jack's changed-file set; treat it as an independent existing integration blocker, not a Jack regression. The latest correction commit `24fe277` currently has no associated check runs.
- Security: source-level review of the Gaming operator payment/finance boundary was performed; full cross-vertical and dynamic security testing remains outstanding.
- The 75% figure is a weighted workstream estimate, not a test pass rate or release-readiness claim.

## Branch / PR state

- Compared with current `development` HEAD `30ecb392fbb3384ad350b978b29e423bfb5bd5cd`, the feature branch is **137 commits ahead / 0 behind**; `development` is the merge-base. No rebase or merge was performed.
- Jack PR **#131** is already open against `development`, and GitHub reports `mergeable: true` (no merge conflict) after test and CI corrections. Owner approval is still required before merging.
- No Jack changes have been merged into `development`; `main` remains untouched.
- Preserve all historical branches and PRs. Do not merge this branch without explicit owner approval.

## Next actions

1. Finish cross-vertical permission, branch, finance, and report audit.
2. Add any missing isolation/regression tests without removing existing behavior.
3. Run focused and full CI validation against an eligible exact HEAD.
4. Update this status/checkpoint with actual test and CI outcomes.
5. Prepare the branch for owner review; do not merge without explicit approval.


## 2026-12-13 integration-readiness update

- Current branch head before this checkpoint refresh: `983b4c3751bbb78493d0333aa04e1e752d6ef236` (`security(ci): enforce read-only Jack formatter check`).
- Live compare: `development` `30ecb392fbb3384ad350b978b29e423bfb5bd5cd` is the feature branch merge base; feature is 137 commits ahead and 0 behind. PR #131 is open, targets `development`, and GitHub reports it mergeable without conflicts.
- Corrected the only Jack-specific failure found in the last MySQL suite: assert the serialized paid amount against the value returned by the same database driver, rather than hardcoding SQLite's `0` representation. The same test failed under MySQL with `0.0000`; this is a test portability fix, not a production behavior change.
- Static review verified the operator's limited invoice projection, branch-authorized shared-ledger payment path, fail-closed account/category destination resolution, and narrow chart-account mapping (`ensureForGamingPayment`).
- Remaining merge blockers: complete exact-head CI; resolve or explicitly disposition the inherited Assistant 4 AI-browser disclosure failure if its rerun remains red; complete runtime cross-vertical owner/operator and branch-isolation validation. Do not merge without explicit owner approval; leave `main` unchanged.


## 2026-12-13 final preparation update

- Exact feature head reviewed before this checkpoint update: `983b4c3751bbb78493d0333aa04e1e752d6ef236`; live compare with `development` `30ecb392fbb3384ad350b978b29e423bfb5bd5cd`: 137 ahead / 0 behind; development remains the merge-base.
- PR #131 is open, targets `development`, and GitHub reports `mergeable: true`; no merge has been performed.
- The MySQL portability assertion was corrected in `24fe277`; it now compares the serialized paid amount to the persisted database-driver value `$bill->paid_amount`.
- CI workflow hardening committed as `6ab4557` and `983b4c3`: formatter workflow is now read-only (`contents: read`, `persist-credentials: false`, `vp fmt --check`) and no longer pushes commits or dispatches other workflows.
- Current-head CI for `983b4c3` has been triggered; latest observed checks were queued/in progress. A previous Assistant 4 browser disclosure test failed on parent HEAD and is outside Jack's changed-file set; a fresh rerun is part of the current CI gate.
- `main` remains at `e8a458e96ed9d49595469aaa0a87c5961a044729` and untouched. Do not merge until required checks are green and the owner explicitly approves.

## 2026-12-13 — Branchless dashboard entry guidance

- Root cause confirmed: Gaming, Hospitality and Restaurant workspace entry services previously returned 404 when no accessible active branch existed; the shared navigation could still expose those entry links.
- Added a shared Persian branch-setup dialog to workspace cards and command-center shortcuts. It intercepts branch-bound navigation before Inertia requests and disables link prefetch while no active branch exists.
- The guide links to branch management only when the current user has `branches.view`; otherwise it instructs the user to contact the workspace owner/manager.
- Server entry routes for Gaming, Hospitality and Restaurant now redirect a genuinely branchless, authorized workspace to its existing branch-management page. If active branches exist but the current user has no branch access, the server continues to deny access (403).
- Added frontend contract coverage, cross-vertical branchless-entry feature tests, and a Gaming branch-isolation regression test. Local execution and PR/CI validation remain pending; this environment cannot resolve GitHub for a local checkout, and repository coordination requires owner approval before opening a PR.

## Current execution record

- Implementation commit: `529fa617273b7eb7a54eb06f0c1e263179662315` on `feature/lenya-business-dashboards-jack`.
- Branch delta after the implementation and documentation updates: 3 commits ahead, 0 behind; 14 implementation files changed.
- `development` remains `df0bf1158ffca5f848de782b65c7e256fe200f73`.
- `main` remains `e8a458e96ed9d49595469aaa0a87c5961a044729`.
- GitHub Actions has no run associated with this commit yet. A local checkout attempt failed because this environment could not resolve `github.com`; the tests are added but are not claimed as executed.
- Pull request creation and merge remain pending explicit project-owner approval.
