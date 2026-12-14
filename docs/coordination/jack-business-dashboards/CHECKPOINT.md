# Jack — Business Dashboards Recovery Checkpoint

## Verified repository state

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active work branch: `feature/lenya-business-dashboards-jack`
- Integration target: `development`
- Original merge base: `ad7fb51ea3d10cae8d208f21e28a356953de8ec8`
- Latest reviewed implementation snapshot: `df09e30869740dbc6c2f7a03844150cb37ee0669`; latest reviewed branch HEAD before this checkpoint refresh: `983b4c3751bbb78493d0333aa04e1e752d6ef236`
- Development HEAD at review: `30ecb392fbb3384ad350b978b29e423bfb5bd5cd`
- Main HEAD at review: `e8a458e96ed9d49595469aaa0a87c5961a044729`
- Feature vs development: 137 commits ahead / 0 behind; current development HEAD is the merge-base. No rebase required.
- Estimated overall progress: 75%; implementation approximately 85%; current-HEAD validation remains pending.
- The prior checkpoint referenced implementation HEAD `2bd75eede7c29540ab6f82ababa6e7698d5667ec`; 38 commits have since accumulated on the Jack branch.

## Resume point

The existing Lenya Home and business dashboard entry foundation is implemented. Gaming owner/operator separation and limited invoice-payment flow have been added. The current work is the cross-vertical authorization, branch-selection, and regression audit; implementation is not yet validated for release.

## Confirmed product and security decisions

1. Lenya Home remains the authenticated `/dashboard` workspace center.
2. A business workspace with no active branch must route to the existing branch-management flow; it must not enter a dashboard that requires a missing branch.
3. Gaming, Hospitality, Restaurant/Cafe, and Store must use their existing backend services, routes, and shared finance system. Do not fork data or create parallel ledgers.
4. Owners retain their operational and configuration capabilities.
5. Gaming invoice receipt is separate from general finance visibility and management.
6. Gaming operators require both daily Gaming operation access and the narrow invoice-receipt permission; those permissions do not grant general finance access.
7. Gaming configuration is separate from daily operations. Existing authorized branch-manager and organization-manager scopes must remain intact.
8. Gaming management reports require the dedicated report permission.
9. An operator receives only the relevant invoice total, paid/remaining amount, currency, and status—not invoice line items, payment history, workspace-wide finance data, finance references, or ledger identifiers.
10. Operator payment destination selection fails closed unless one unambiguous active account and one active income category are configured for the current branch/currency and workspace.
11. Session end creates the invoice; payment is a separate auditable, idempotent shared-ledger transaction.
12. Gaming, Hospitality, and Restaurant use the authorized branch switcher. Store continues through shared Operations; do not invent a separate global selector until the intended aggregate-vs-branch semantics are settled.

## Implemented areas to preserve

- Lenya Home naming/navigation and business-specific dashboard entries.
- First-branch recovery from workspace cards.
- Return-to-Home links across the vertical dashboards, shared Operations, and operational reports.
- Branch switcher for Gaming, Hospitality, and Restaurant.
- Vertical-aware workspace-card read/write capabilities and read-only display.
- Gaming role permissions for operations, configuration, payment receipt, and reports.
- Limited operator invoice payload and destination resolution.
- Shared-ledger payment write path with branch authorization, bill locking, idempotency, and audit.
- Added Gaming workflow, Workspace permission, and Core Workspace frontend tests.

## Current review findings

- Workspace-card capability props are resolved server-side from the active Tenant/Workspace context and branch membership data.
- Store's `SharedOperationsService::pageData` applies Tenant/Workspace scoping and derives allowed active branch IDs. Branch-scoped users are constrained to their active assignments; shared customer/supplier directories are further filtered to parties referenced by documents in those branches.
- Store intentionally remains on shared Operations and has no separate branch switcher. Avoid creating a parallel selector or data path without a defined aggregate-vs-branch product decision.
- Hospitality and Restaurant `accessibleBranches` methods return only active branches in the current Tenant/Workspace/Organization. Workspace-wide roles see all applicable branches; organization managers see their organization; ordinary members see only assigned branches.
- Existing tests include Store route and tenant isolation coverage, branch-scoped party-directory denial, Restaurant branch-manager scope, Hospitality cross-branch denial, and branch-membership isolation. This is test inventory only; none has been executed in this session.
- Gaming service checks Tenant, Workspace, Organization, Branch, membership, and branch scope before exposing or mutating data.
- Gaming operator payment runs through the narrow `executeForGamingPayment` entry point; the shared ledger re-checks active membership, required Gaming permissions, subscription write entitlement, and branch access.
- Operator invoice response omits bill items and general financial references. Test coverage asserts these omissions and denies configuration/report access.
- Store relies on shared Operations branch scoping and inventory-management semantics; audit this carefully before changing UI behavior.
- Full four-vertical authorization and owner/operator parity have not yet been established.

## Validation status

- 17 Gaming feature test methods and 9 Workspace permission unit test methods are present, along with expanded frontend contract assertions.
- Parent HEAD `df09e308` CI: SQLite/full tests, static quality (PHP/ESLint/TypeScript/Oxfmt), production build, dependency security audit, and Payment Gateway passed. MySQL 8.4 and Assistant 2 MySQL validation both failed on one driver-format assertion at `GamingSessionWorkflowTest.php:996` (`'0'` vs `'0.0000'`); fixed in `24fe277` using `(string) $bill->paid_amount`. Exact-head CI on `983b4c3` has been triggered and was queued/in progress at the last poll; no final result is claimed.
- AI Browser Validation at parent HEAD `df09e308` failed one unrelated Assistant 4 disclosure assertion (expected disclosure count 1, actual 0). The test file is byte-identical on `development` and this feature branch and is outside Jack's diff. Exact-head CI for `983b4c3751bbb78493d0333aa04e1e752d6ef236` is currently queued/running; its fresh AI-browser check will determine whether the inherited Assistant 4 disclosure failure remains.
- Gaming source-level security review is partial; dynamic and cross-vertical security testing remains.

## Next exact work

1. Continue with Store and Hospitality/Restaurant entry and branch-scope review, then verify owner and role capabilities across all verticals.
2. Review shared finance/report endpoints for branch scoping and unauthorized access; preserve the single shared ledger.
3. Add missing backend isolation and frontend interaction tests.
4. Run focused PHP and frontend tests first, then full SQLite/MySQL 8.4, static quality, build, browser/accessibility, and security workflows.
5. Record exact commit SHAs and results. Open a PR only after explicit owner approval; merge only after explicit approval.
6. Do not touch `main`, do not push directly to `development`, and do not delete, rename, rewrite, or force-push any existing branch.


## 2026-12-13 resume checkpoint

1. Branch HEAD before this checkpoint refresh: `24fe2772106a4c4faf78f134724c3ee707527697`.
2. Latest development HEAD / merge-base: `30ecb392fbb3384ad350b978b29e423bfb5bd5cd`; feature ahead 133 / behind 0.
3. PR #131 is open to `development`; GitHub reports no merge conflict. `main` remains untouched.
4. Jack-specific fix committed: MySQL/SQLite assertion now uses `(string) $bill->paid_amount`; no application code changed in that test-only correction.
5. Static security review: Gaming read projection and `executeForGamingPayment` keep invoice receipt separate from finance visibility; permission rechecks include active tenant/workspace membership, gaming.manage, gaming.payments.receive, write entitlement, and branch scope. Operator payment destination selection fails closed unless one active branch account and one active income category exist; chart mapping is limited to the selected account/category.
6. Parent-HEAD CI was green for SQLite, static quality, TypeScript, frontend contracts/build, dependency security and payment gateway. MySQL suite failure was the one cross-driver assertion fixed above; rerun required.
7. Independent blocker: Assistant 4 AI-browser disclosure test failed on parent HEAD, while its test source is unchanged in development and Jack's diff. Do not alter that AI scope on Jack's branch; request its owning workstream to resolve it.
8. Next: obtain new exact-head CI results, finish runtime branch/role matrix checks, refresh PR #131 description, and only merge after the owner's explicit approval. Preserve branch history; no force push; do not touch `main`.


## 2026-12-13 final preparation update

1. Exact feature head reviewed before this checkpoint refresh: `983b4c3751bbb78493d0333aa04e1e752d6ef236`; `development` HEAD / merge-base: `30ecb392fbb3384ad350b978b29e423bfb5bd5cd`; feature ahead 137 / behind 0.
2. PR #131 remains open, targets `development`, and GitHub reports mergeable without conflicts. No merge has been done.
3. Cross-driver assertion fix is in commit `24fe2772106a4c4faf78f134724c3ee707527697`; it reads back the persisted zero amount rather than hardcoding SQLite's representation.
4. CI hardening commits `6ab4557` and `983b4c3` reduce formatter workflow permissions to `contents: read`, disable credential persistence, use `vp fmt --check`, and remove push/dispatch capabilities.
5. Exact-head tests and security runs for `983b4c3` were triggered; at last poll, full tests, MySQL 8.4, dependency audit, AI Browser, payment, Assistant 2, and other workstreams were queued/in progress. No final all-green status is claimed.
6. The prior AI Browser failure is in an unchanged Assistant 4 test outside Jack's changed-file set; the new exact-head run remains the authoritative disposition.
7. `main` is still `e8a458e96ed9d49595469aaa0a87c5961a044729`, untouched. Merge only after required checks pass and the owner explicitly approves.

## 2026-12-13 — Branchless dashboard entry remediation

- Verified post-PR #131 base: `development` commit `df0bf1158ffca5f848de782b65c7e256fe200f73`; Jack's authorized feature branch was fast-forwarded to this development commit without rewriting history.
- The branchless-entry issue was caused by `workspaceEntryBranchId()` aborting with 404 in Gaming, Hospitality and Restaurant, plus command-center links that did not inspect the active-branch count.
- A shared `WorkspaceBranchSetupDialog` now explains the required steps and conditionally exposes the branch-management link only to users with `branches.view`. Workspace cards and branch-bound command-center shortcuts prevent navigation and prefetch until at least one active branch exists.
- Backend entry services return a branch only when an accessible active branch is available. If there are no active branches, the user is redirected only when they have `branches.view`; if active branches exist but are outside the user's scope, the request remains forbidden.
- Tests added: three branchless vertical-entry redirects; frontend guard/dialog contract; Gaming branch-scope denial when the user has no active accessible branch but another active branch exists.
- Do not merge this PR without the project owner's explicit approval; keep `main` unchanged.

## Current execution record — 2026-12-13

- Implementation commit: `529fa617273b7eb7a54eb06f0c1e263179662315` (parent/base: `df0bf1158ffca5f848de782b65c7e256fe200f73`); two subsequent documentation-only commits record validation state.
- Changed files: 14. The commit is one commit ahead of `development` and contains no merge or history rewrite.
- GitHub Actions runs for this commit: none returned for push or pull_request events at review time.
- Local tests were not run: `git clone` could not resolve `github.com` in the execution environment.
- Next validation gate: obtain owner approval to open the draft PR, then run focused PHP feature tests, frontend CoreWorkspace contracts, static analysis, and CI. Do not merge until the results and owner approval are complete.
