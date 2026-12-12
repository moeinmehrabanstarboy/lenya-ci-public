# Jack — Business Dashboards Mission Status

- Mission: Unified Lenya Home and business-specific dashboards
- Assistant: Jack
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-business-dashboards-jack`
- Base branch: `development`
- Base commit at branch creation: `ad7fb51ea3d10cae8d208f21e28a356953de8ec8`
- Current HEAD: `2bd75eede7c29540ab6f82ababa6e7698d5667ec`
- Current `development` HEAD: `7b3e803a0cf8b4d5db90ef1ae89ac1dc02a3352a` (2 unrelated commits ahead of the base; branch intentionally not rebased/merged during implementation)
- Current `main` HEAD: `e8a458e96ed9d49595469aaa0a87c5961a044729` (untouched)
- Progress: 35% (home/navigation and Gaming permission/payment foundations implemented; full vertical audit, remaining dashboard integration, and final validation still outstanding)
- Last updated: 2026-12-12 UTC

## Completed
- Verified repository identity, governance rules, current branch and initial base SHA.
- Created the dedicated branch from the then-current `development` HEAD.
- Registered the owner-authorized Jack workstream in `AGENTS.md` and `docs/coordination/branch-governance.md`.
- Added durable `STATUS.md`, `CHECKPOINT.md`, and `DECISIONS.md` recovery/product records.
- Repositioned the existing `/dashboard` as `خانه Lenya` without replacing the existing workspace center.
- Kept existing `WorkspaceCard` industry routes and changed the action labels to dedicated business dashboards.
- Added a first-branch action for new business workspaces so the first dashboard link does not route into a missing-branch 404.
- Corrected workspace-card read-only state to respect vertical-specific write permissions; added typed `canWriteGaming` and `canWriteHospitality` capabilities and branch-manager Gaming write access.
- Added a visible return link to Lenya Home on the Gaming, Hospitality, Restaurant, Store, and shared Store/Operations live pages.
- Added `gaming.payments.receive` and `gaming.configuration.manage` as distinct custom-role permissions; built-in owner/admin/manager roles receive both.
- Kept day-to-day Gaming operations distinct from tariff, package, service-catalog, and station-setup configuration; ordinary operators do not receive configuration controls or backend authorization.
- Preserved branch-manager and organization-manager branch-scoped configuration rights.
- Added limited operator invoice payloads containing only the relevant bill totals, paid/remaining amount, currency, and status; finance references, bill items, payment history, and aggregate finance remain excluded for operators.
- Added server-side operator payment destination resolution only when exactly one active branch-local account in the bill currency and one active income category exist; no default account/category is invented or exposed.
- Added a narrow shared-ledger transaction entry point for Gaming invoice receipts, preserving branch authorization, bill locking, idempotency, and audit.
- Made operator payment idempotency stable across later changes to server-resolved account/category configuration.
- Restricted Gaming management reports and report JSON to `reports.view`; the operator navigation entry is hidden and direct requests are denied.
- Added unit, feature, and frontend contract tests covering role boundaries, limited invoice payload, configuration denial, report denial, ambiguous destinations, replay/idempotency, Home navigation, and first-branch entry.

## In progress
- Complete source-level audit of all four vertical dashboards, branch selection, onboarding, and owner/operator permissions.
- Review shared finance and report authorization across Store, Restaurant, and Hospitality without introducing parallel systems.
- Review all changed source and test patches for regressions before opening any review request.

## Remaining
- Verify every vertical's real backend data, route entry, branch switching, and owner access end-to-end.
- Verify all owner operational tasks remain available in single-branch and multi-branch workspaces.
- Add any missing backend tests for Tenant/Workspace/Branch isolation and unauthorized finance routes.
- Run PHPUnit unit/feature/integration tests, frontend contracts, TypeScript, formatter, and production build.
- Run SQLite and MySQL 8.4 migration/integration checks where infrastructure is available.
- Run browser/responsive/accessibility checks and security scenarios.
- Review exact-head GitHub Actions and remediate failures.
- Complete the final implementation docs and prepare the branch for owner review.

## Validation
- Tests added: `tests/Unit/Workspaces/WorkspacePermissionTest.php`, `tests/Feature/Gaming/GamingSessionWorkflowTest.php`, `tests/Frontend/CoreWorkspace/core-workspace.test.mjs`.
- Tests executed: none yet. The local clone attempt failed because the execution environment could not resolve `github.com`; no PHP/Node test result is being claimed.
- GitHub Actions: no runs for this branch HEAD under `push` or `pull_request`; workflows do not currently run for this branch without an approved PR/eligible trigger.
- Security review: static review of the new Gaming invoice/finance authorization path completed; full dynamic audit remains pending.

## Branch / PR state
- Dedicated branch is 65 commits ahead of its original base and 2 commits behind current `development`; the two development commits are mobile Solutions-menu CSS and its frontend test, unrelated to this mission.
- No PR opened because repository governance explicitly marks PR creation as owner-approval-required.
- No merge to `development` or `main` has occurred. Existing Draft PR #104 remains untouched.

## Blockers
- Local source checkout and test execution are blocked by DNS/network resolution failure for `github.com` in the execution environment.
- GitHub Actions execution for this branch requires an eligible workflow trigger; opening a PR is governed by explicit owner approval.
