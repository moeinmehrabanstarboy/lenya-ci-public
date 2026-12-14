# Fakap — Recovery Checkpoint

## Repository state

- Repository: moeinmehrabanstarboy/lenya-ci-public
- Working branch: feature/lenya-pricing-dashboard-fakap-2026-12-13
- Source code validated by exact-head CI: 4166921daa5d6c04bd71a8f7700c9e5d815d3787
- Latest development: 9fa5dc1f17e243845979df6fa1a669ed09770ac8
- Main (unchanged): e8a458e96ed9d49595469aaa0a87c5961a044729
- PR #141: feature -> development; open, not merged
- PR reviews/review threads: none
- Branch comparison before this final documentation-only checkpoint correction: 224 commits ahead, 0 behind development; the feature branch remains synchronized to the latest development.
- Mission progress: 95%
- Checkpoint time: 2026-12-13 16:27 -08:00 (2026-12-14 00:27 UTC)

## Last completed work

1. Recovered from the previous 82% checkpoint at old source SHA 1167f8c; did not recreate the branch or restart completed work.
2. Verified the full Fakap implementation and the central admin plan catalogue. Enterprise is in the managed plan allow-list and can receive a finite cap/modules while remaining unpublished.
3. Fixed the browser accessibility test's timing: wait for the dashboard reveal to reach opacity 1 before running Axe. No production color or WCAG rule was relaxed.
4. Confirmed and retained the dedicated fakap-workspace-browser workflow; removed the temporary duplicate job from tests.yml.
5. Re-ran exact-head CI on source SHA 4166921. All applicable tests, browser, security, payment, SQLite and MySQL workflows completed successfully.
6. Updated PR #141 validation text with the earlier results; it must now be refreshed with the final MySQL success counts.

## Recent commits in this continuation

- a79723cd963b3354b344ab1265aaadef6fb70164 — temporary PR-head browser job in the general test workflow.
- c8000f92cbd69710909e43889b6c46edf55100d5 — Axe waits for dashboard reveal completion.
- d3fef2ac4ef149a8cdebe7935e2fa3fdad7d196f — Oxfmt formatting of Fakap browser test.
- 4166921daa5d6c04bd71a8f7700c9e5d815d3787 — remove duplicate browser job; retain the dedicated workflow.

## Files changed in the continuation

- tests/Browser/Fakap/fakap.browser.test.mjs — stabilize the desktop Axe timing; formatting applied.
- .github/workflows/tests.yml — temporary duplicate Fakap job was added and then removed; final branch keeps the dedicated browser workflow only.
- docs/coordination/fakap-workspace-pricing-dashboard/ — status, checkpoint, tasks, roadmap, changelog and test report refreshed in this documentation pass.
- PR #141 body — updated with exact-head validation and pending items.

## Exact-head test results on source SHA 4166921

- Main SQLite Laravel suite: 1,213 passed, 0 failed, 13 skipped, 10,121 assertions.
- SQLite workflow regression and migration rollback/reapply: passed.
- SQLite Loyalty regression: 8 passed, 57 assertions.
- Fakap Playwright: 7 passed, 0 failed, 0 skipped.
- Operations MySQL 8.4: 1,212 passed, 0 failed, 1 skipped, 9,588 assertions; all three new migrations rolled back and reapplied successfully.
- Assistant 2 MySQL 8.4: 1,212 passed, 0 failed, 1 skipped, 9,588 assertions; all three new migrations rolled back and reapplied successfully.
- Assistant 1 regression: 124 passed, 865 assertions.
- Assistant 2 SQLite/regression: 67 passed, 402 assertions; quality, TypeScript, Oxfmt, frontend contract and build passed.
- Assistant 3 Memory/RAG: 38 passed, 300 assertions.
- Vandar payment: 42 passed, 241 assertions.
- Composer/npm security audit passed; npm audit reported zero vulnerabilities.
- Static PHP quality, ESLint, TypeScript generation, Oxfmt, OpenAPI lint, frontend contract tests and production build: passed.

No test failure remains on the validated code SHA. Earlier runs on older/cancelled commits had transient formatting/animation timing findings and a cancelled MySQL cleanup deadlock; those are superseded by the successful exact-head runs above.

## Decisions that must not be changed casually

- Tenant remains the billing/payer account because the existing subscription is tenant-owned.
- Personal Workspace and Personal Finance are owner-specific, permanent and outside commercial quota.
- All business families use one shared Tenant-level business_workspaces quota. Foreign membership is not counted against the joining user's own quota.
- Archived business workspaces continue consuming quota.
- Downgrade requires owner selection; over-capacity workspaces become read-only and are never deleted.
- Legacy plan contracts stay intact. The new catalogue is distinct from historical business/growth plan records.
- Prices and provider IDs remain unset; never create fake payment success.
- Enterprise remains unpublished until a finite capacity, module set and commercial terms are approved.
- Optional members/branches limits remain unset until commercial policy is approved.
- Module eligibility is checked by profile, module entitlement, role and scope, and workspace state.
- /ai and Juliet visual/audio experience are out of scope.

## Remaining blockers / owner actions

1. Explicit owner approval is required before merging PR #141 into development; the repository instructions explicitly prohibit an unapproved merge.
2. Owner local acceptance remains required before any main release.
3. Real-app tablet/RTL/visual review and pixel-level comparison remain a manual acceptance item; the current Playwright harness is fixture-based.
4. Commercial pricing, provider price IDs, Enterprise publication and member/branch limits remain intentionally unset pending owner decisions.

## Exact resume sequence

1. Fetch current feature branch HEAD and compare it with development/main; documentation-only commits may have advanced the branch beyond the validated source SHA.
2. Read this checkpoint and STATUS.md before making changes.
3. Do not rerun the already-passed test matrix unless source code or workflows change; documentation-only edits do not affect the validated app source.
4. Review the current PR #141 diff and checks.
5. Wait for explicit owner approval before merging the PR into development.
6. Keep main unchanged until the owner's local acceptance and release approval.

## Stop point

The implementation and exact-head remote CI are complete on source SHA 4166921. The task is stopped at owner review, local visual acceptance and commercial decisions—not at implementation or test recovery.

## Follow-up checkpoint — contracting party-directory 403 resolved

**Last validated application head:** `61c45a5b5e1b9bbd516a5c5987add2d7d561d6ad`

### Exact issue and fix
- Symptom: opening the party directory from the Employer / Lead Contractor popup returned 403 because `/operations/parties` inherited the `operations|inventory` profile/plan gate.
- Contracting profiles use Projects and Project Accounting. The party directory is now allowed through the Projects entitlement for contracting profiles.
- Its data response is party-only, and branch-scoped access uses project/contract references within permitted branches.
- Other Operations/Inventory routes remain locked behind `operations|inventory`.

### Verified remote checks
- SQLite: 1,216 passed / 13 skipped / 10,164 assertions.
- Operations MySQL 8.4: 1,215 passed / 1 skipped / 9,631 assertions; migrations rolled back and reapplied.
- Assistant 2 MySQL 8.4: 1,215 passed / 1 skipped / 9,631 assertions; migrations rolled back and reapplied.
- Fakap browser: 7/7.
- Static quality, frontend contracts/build, security, Assistant 1/3 and Vandar: passed.
- Exact run IDs and detail are in TEST-REPORT.md.

### Resume instructions
1. Fetch the feature branch and compare local HEAD with the new exact head above.
2. Review the latest source files and this checkpoint before changing anything.
3. Do not merge PR #141 without explicit owner approval.
4. Keep main unchanged pending owner local acceptance and release approval.

### Remaining owner action
Pull the feature branch locally, then verify both Employer and Lead Contractor links from the project popup. Confirm that registration works and that inventory routes remain forbidden for the contracting profile. The local visual/app acceptance has not been performed by the owner yet.
