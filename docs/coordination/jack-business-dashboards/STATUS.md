# Jack — Business Dashboards Mission Status

- Mission: Unified Lenya Home and business-specific dashboards
- Assistant: Jack
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-business-dashboards-jack`
- Integration target: `development`
- Original merge base: `ad7fb51ea3d10cae8d208f21e28a356953de8ec8`
- Latest reviewed implementation snapshot: `22a70c7a4b5ec5c0f3a601cc06fafc3bffb3dc70` (documentation-only commits since implementation snapshot `8cb9c492fce5aba257abce283ca74356dc9ec67d`)
- Development HEAD at review: `b8ad290b66eef08286c673a53c11cf7b687aa774`
- Main HEAD at review: `e8a458e96ed9d49595469aaa0a87c5961a044729` (unchanged)
- Estimated overall mission completion: **65%**
- Implementation completion estimate: **75%**
- Final automated validation completion: **0%** (not yet executed)
- Last reviewed: 2026-12-12 UTC
- Current feature HEAD after documentation updates: `22a70c7a4b5ec5c0f3a601cc06fafc3bffb3dc70`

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
- Tests executed on the current branch: **none confirmed**. No PHPUnit, Node, TypeScript, formatter, build, SQLite, or MySQL pass is claimed.
- GitHub Actions for reviewed HEAD `22a70c7a4b5ec5c0f3a601cc06fafc3bffb3dc70`: no push workflow runs were returned; no eligible PR run was found for this branch.
- Security: source-level review of the Gaming operator payment/finance boundary was performed; full cross-vertical and dynamic security testing remains outstanding.
- The 65% figure is a weighted workstream estimate, not a test pass rate or release-readiness claim.

## Branch / PR state

- Compared with current `development`, the feature branch is **105 commits ahead / 29 commits behind** and has diverged from the common merge base. No rebase or merge was performed.
- No Jack PR is open. Repository governance requires explicit owner approval before opening the integration PR.
- No Jack changes have been merged into `development`; `main` remains untouched.
- Preserve all historical branches and PRs. Do not merge this branch without explicit owner approval.

## Next actions

1. Finish cross-vertical permission, branch, finance, and report audit.
2. Add any missing isolation/regression tests without removing existing behavior.
3. Run focused and full CI validation against an eligible exact HEAD.
4. Update this status/checkpoint with actual test and CI outcomes.
5. Prepare the branch for owner review; do not merge without explicit approval.
