# Lenya Club — Development Checkpoint

Updated: 2026-12-20 (UTC)

## Git state

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/lenya-club-personal-experience`
- Checkpoint parent / implementation HEAD: `20bfde251cc83cf12ce90bbf43f461bbab0480cb`
- Branch creation base: `development@4abfec3d804688cd7e00721346ae2904976e0114`
- Protected reference at branch creation: `main@0339f608ea3055254128e7008210a1311838a14d`
- The mission branch is the only ref modified by this work. No merge or PR was performed.

## Current stage

Phase 1 foundation and initial Phase 2 route/page delivery. This is not a completed mission and is not yet ready to merge.

## Completed

- [x] Created the dedicated branch from the verified latest `origin/development` SHA after confirming the mission branch did not exist.
- [x] Added `lenya_club_levels`, `lenya_club_xp_ledger`, and `lenya_club_settings` tables, seeded the five initial Persian levels and default XP controls, and added the additive `platform_missions.xp_reward` field.
- [x] Added Eloquent models for Club levels and append-only XP entries.
- [x] Added `LenyaClubExperienceService`: authenticated user scoping, user-row serialization, operation-key idempotency, immutable ledger writes, daily/weekly caps, level progress and XP history.
- [x] Connected the XP award service to trusted automatic mission completion and approved manual mission submissions. Spendable platform points remain separate.
- [x] Exposed mission XP to the user mission list and made XP independently configurable by platform admins in the existing mission editor.
- [x] Added authenticated `GET /club` and platform-admin `/admin/growth/club` routes inside the existing authenticated Growth admin middleware group.
- [x] Added Persian/RTL Inertia pages for the Club home and its initial management center; added sidebar navigation without changing the existing dashboard shell.
- [x] Added initial feature tests for XP idempotency, separation from redeemable points, server-side daily cap, mission completion XP and append-only behavior.
- [x] Added controls so disabling Club also stops new XP awards; the zero-XP base level cannot be disabled or moved above zero.

## Files changed

New files:

- `database/migrations/2026_12_20_120000_create_lenya_club_experience_tables.php`
- `app/Models/LenyaClubLevel.php`
- `app/Models/LenyaClubXpLedger.php`
- `app/Services/LenyaClub/LenyaClubExperienceService.php`
- `app/Http/Controllers/LenyaClubController.php`
- `app/Http/Controllers/Growth/LenyaClubAdminController.php`
- `resources/js/pages/club/index.tsx`
- `resources/js/pages/admin/growth/club/index.tsx`
- `tests/Feature/LenyaClub/LenyaClubExperienceTest.php`

Modified files:

- `app/Models/PlatformMission.php`
- `app/Services/PlatformMissions/MissionEvaluator.php`
- `app/Services/PlatformMissions/MissionSubmissionService.php`
- `app/Http/Controllers/Growth/PlatformMissionsAdminController.php`
- `app/Http/Controllers/PlatformMissionsController.php`
- `routes/web.php`
- `routes/growth.php`
- `resources/js/components/app-sidebar.tsx`
- `resources/js/pages/admin/missions/index.tsx`
- `resources/js/pages/missions/index.tsx`
- `docs/DEVELOPMENT_CHECKPOINT.md`

## Validation — honest results only

- CI workflow security audit on earlier implementation SHA `39363295adcb896a139cca64ef61f710c9a8b832`: **success**, run `50674935967`. This was before two subsequent hardening commits.
- The tests workflow for `39363295adcb896a139cca64ef61f710c9a8b832` was canceled when commits were pushed rapidly; do not treat it as a pass.
- At the implementation head `20bfde251cc83cf12ce90bbf43f461bbab0480cb`, tests run `50675056615` was pending at the last poll.
- No final-head MySQL migration/suite, browser test, visual QA, WAMP test or full CI result has been confirmed yet.
- No test result is claimed for tests that have not completed.

## Remaining work

1. Verify and repair all final-head SQLite/PHPUnit, frontend contracts, Pint/formatting, TypeScript/Vite, MySQL 8.4 and security CI outcomes.
2. Add daily/weekly/special quests and progress signals with server-validated completion and non-repeatable XP.
3. Build the isolated inventory challenge game and financial intelligence game with scenario-only state; never mutate real stock or accounting data.
4. Extend the Flame Lab using the existing Flame/Visi avatar and assistant infrastructure, with usage quotas and anti-farming controls.
5. Implement QR generation/history/export and poster editor/template persistence and image export.
6. Expand badges, unlockable cosmetics, user profile history and credible activity metrics.
7. Complete the management center for all Club modules, settings, templates, reporting, anomaly review and audited permitted adjustments.
8. Add authorization/isolation tests, browser tests, RTL/light-dark/reduced-motion/responsive/accessibility checks and review SQLite/MySQL behavior.
9. Re-compare against the current `development` before proposing integration. No merge, rebase or cherry-pick is authorized by this assignment.

## Resume protocol

Before continuing, re-fetch GitHub refs and this checkpoint, confirm current branch HEAD and inspect the diff after the recorded checkpoint commit. Continue only on `feature/lenya-club-personal-experience`. Keep `development` and `main` unchanged. The owner must explicitly authorize any merge.


## Lenya Club continuation — 2026-12-20 (latest resume checkpoint)

- Active branch: `feature/lenya-club-personal-experience`
- Latest feature branch commit before this checkpoint: `e3099c4df2469ed1c860f1e1670494e65b1da88e`
- `development`: `45ab2b96570bc65dd87ff787275cef59d16836eb` (read-only for this mission)
- `main`: `0339f608ea3055254128e7008210a1311838a14d` (read-only; unchanged by this mission)
- The branch was compared with the current `development` before continuing; it is behind development because development has advanced separately. Do not rebase or merge implicitly. Re-check the comparison before proposing integration.
- New progress since the prior checkpoint:
  - Server-awarded achievement badges with user-scoped, unique awards and immutable award records; seeded criteria include mission completions, inventory/finance game answers, total correct games and XP thresholds.
  - Badge awards are synchronized after verified automatic/manual mission completion and correct game submissions; the user Club page shows earned and locked badges.
  - The admin controller now supports creating/updating badge definitions with validated criteria and audit events. The badge admin page, protected routes and feature tests have also been added on this feature branch.
  - The badge catalog keeps already-earned badges visible to their owner when the definition is later disabled.
  - The duplicate game-enabled helper that caused PHP process termination was removed; the Club dashboard was also normalized to one set of QR/poster links.
- New/updated badge files:
  - `database/migrations/2026_12_20_260000_create_lenya_club_badges_tables.php`
  - `app/Models/LenyaClubBadge.php`
  - `app/Models/LenyaClubUserBadge.php`
  - `app/Services/LenyaClub/LenyaClubAchievementService.php`
  - `tests/Feature/LenyaClub/LenyaClubAchievementsTest.php`
  - `tests/Feature/LenyaClub/LenyaClubBadgeAdminTest.php`
  - `resources/js/pages/club/index.tsx`
  - `resources/js/pages/admin/growth/club/index.tsx`
  - `app/Http/Controllers/Growth/LenyaClubAdminController.php`
  - `routes/growth.php`
- The latest CI state observed for this exact head:
- security-audit: completed / success — run 50680915897 (https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50680915897)
- operations-mysql: in_progress — run 50680915765 (https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50680915765)
- tests: in_progress — run 50680915733 (https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/50680915733)
- Test truth: no success is claimed unless the exact workflow result above reports success. The previous SQLite run was terminated by a duplicate method in the game service; that method has been removed. Re-run the suite on this head and fix any remaining quality/SQLite/MySQL/security failures.
- Remaining mission work: Flame/avatar progression and level-gated existing avatar catalog; additional quest progression and user profile details; management controls for badge/level content beyond the current initial set; browser/device QA; responsive, RTL, light/dark, Reduced Motion and keyboard accessibility review; final security review and SQLite/MySQL migration rollback/re-apply checks.
- No PR or merge was performed. No commit/push/rebase was made to `development` or `main`. Keep all future code on `feature/lenya-club-personal-experience`.


## Continuation and test-candidate checkpoint — 2026-12-20

### Git state and integration assessment
- Feature branch: `feature/lenya-club-personal-experience`.
- Last application/test commit: `66e95d345aa28fae56397475874d00aa02f276f6`.
- Current development observed: `487e0ba6bc1a554d7523a246e6564c0a74234757`.
- Main observed: `0339f608ea3055254128e7008210a1311838a14d`; unchanged.
- Feature vs development comparison: 59 commits ahead, 1,731 behind, merge base `4abfec3d804688cd7e00721346ae2904976e0114`; 65 feature-side changed paths, 57 overlap with paths changed on development.
- Important discovery: the current development checkpoint `docs/checkpoints/LENYA_CLUB.md` records that the original Club implementation from this feature branch had already been ported/reconciled onto development without merging or changing this feature branch. The current development tree therefore already contains the baseline Club routes/pages, games, Flame Lab, QR/poster tools, badges, XP and administration.
- Development's recorded fully validated Club application snapshot is `ec988735c8f012b1c37bc9fcf5fcbe6e9aac48f4`: SQLite 1,699 tests / 16,872 assertions / 13 skipped, MySQL 1,698 passed / 1 skipped / 16,271 assertions, Assistant 4 browser 14/14, frontend contracts, build, static quality and security successful. This evidence applies to that snapshot only; later development commits are not thereby validated.
- Do not merge, rebase or cherry-pick the entire feature branch into development: the branch is substantially behind and has broad overlapping paths. No integration action was taken.

### Additional completion on this feature branch
- Repaired the previously failing badge-admin criteria assertion so JSON object key order is irrelevant.
- Removed two unused imports found by the exact earlier CI quality run.
- Added XP-gated Visi avatar selection. The server validates each selection; the browser cannot unlock a locked figure by submitting a direct request. Unlock thresholds follow the administrator-managed Club levels, with safe fallback thresholds.
- Added avatar tests for locked and unlocked figures, custom level thresholds, invalid figures, and unauthenticated access; strengthened the frontend contract.
- Daily/weekly XP caps and progress now use the configured Platform Missions timezone and UTC storage boundaries. Added a midnight/week-boundary regression test.
- Added a one-year, timezone-aware consecutive XP-earning streak and displayed it on the personal Club dashboard with precise wording.
- Added administrator aggregate analytics for active Club users, XP, badges, games, QR, posters and Flame usage; added a privacy-limited feed of Club administrative audit events.
- Added recurring-mission prioritization plus server-derived per-user progress values and percentages to the Club dashboard; added a regression test that ensures another user's progress is not exposed.
- Existing user and admin isolation controls remain covered by the feature tests for Flame quota, badges, games, QR and posters.

### Files changed in this continuation
- `app/Ai/Flame/FlameAvatarCatalog.php`
- `app/Http/Controllers/Settings/ProfileController.php`
- `app/Http/Controllers/Growth/LenyaClubAdminController.php`
- `app/Http/Controllers/LenyaClubController.php`
- `app/Services/LenyaClub/LenyaClubExperienceService.php`
- `resources/css/settings-avatar.css`
- `resources/js/pages/settings/avatar.tsx`
- `resources/js/pages/admin/growth/club/index.tsx`
- `resources/js/pages/club/index.tsx`
- `resources/js/pages/club/games/attempt.tsx`
- `resources/js/pages/club/poster/index.tsx`
- `tests/Feature/LenyaClub/LenyaClubBadgeAdminTest.php`
- `tests/Feature/LenyaClub/LenyaClubExperienceTest.php`
- `tests/Feature/Settings/FlameAvatarPreferenceTest.php`
- `tests/Frontend/AI/avatar-selection-contract.test.mjs`

### Validation — exact references only
- Previous failure evidence on implementation SHA `e3099c4df2469ed1c860f1e1670494e65b1da88e`: SQLite tests failed one order-sensitive badge criteria assertion; static quality flagged unused `Trophy` and `Palette` imports; MySQL suite also failed. The identified issues were corrected on this feature branch.
- Security audit for application/test commit `66e95d345aa28fae56397475874d00aa02f276f6`: SUCCESS, run `50691352667`.
- Tests workflow for `66e95d345aa28fae56397475874d00aa02f276f6`: PENDING at checkpoint time, run `50691352691`; no job had started/reported yet. Do not claim SQLite, static quality, frontend contract or build success until it completes.
- MySQL 8.4 workflow: IN PROGRESS at checkpoint time, run `50691347904`, backend/test SHA `588bbeefba98b207aa623bc2870873782f382d4b`. Migrations were running; the full Laravel suite and rollback/reapply steps were pending. The subsequent `66e95d3...` commit changed only the Club frontend page; backend code is unchanged from the MySQL-tested SHA.
- Feature-branch Settings browser visual QA was not run: `.github/workflows/settings-browser.yml` is push/PR-triggered only for `development`, and this branch has no available workflow-dispatch action in the connected GitHub tools. Owner-side Windows/WAMP visual acceptance remains pending.
- No local PHP, Node, TypeScript, build or browser command was executed in this GitHub-only environment.

### Next actions
1. Poll tests run `50691352691` and MySQL run `50691347904`; fetch logs and repair any exact-head failure.
2. Run/record another exact-head security, SQLite/quality, MySQL and migration rollback/reapply validation after any fixes.
3. Have the owner pull a test candidate and perform Windows/WAMP smoke and visual acceptance without running destructive migrations against an unbacked-up local database.
4. For integration, port only the incremental deltas listed above to the latest development tree or prepare a properly based review branch after explicit direction. Do not merge/rebase this 1,731-commit-behind feature branch wholesale.
5. Keep `main` unchanged. No PR, merge, rebase or cherry-pick was performed.


## CI failure diagnosis and regression repair — 2026-12-20

- Exact SQLite run `50691352691` on code SHA `66e95d345aa28fae56397475874d00aa02f276f6`: FAILED — 1,474 tests, 13,295 assertions, 3 failures, 13 skipped. No later quality/frontend/build stage was run because PHPUnit failed.
- Exact failures:
  1. XP streak fixture expected 2 but returned 1; the Carbon test clock was pinned to UTC while asserting Berlin local calendar dates.
  2. Weekly XP profile test included the previous Sunday record; weekly caps must explicitly use ISO Monday to match Platform Missions' `o-W` period key.
  3. Avatar unlock fixture requested 700 XP while the seeded daily cap is 500, so the award was correctly capped and the avatar remained locked.
- Fixes committed sequentially on this feature branch:
  - `7157a0c7479c77f500b603a0099bec75a95c4024`: use explicit `Carbon::MONDAY` weekly boundaries for XP cap and profile queries.
  - `0d08b1e27e26ab9a52d5fc7bcc6b5b3c4bf988d3`: pin timezone-sensitive tests using a Europe/Berlin test clock so the local-date fixture is unambiguous.
  - `38d5587b44f2313b8c8171c3aeda379206a2edf2`: raise the daily XP cap only in the 700-XP avatar-unlock test fixture.
- Latest application/test SHA: `38d5587b44f2313b8c8171c3aeda379206a2edf2`.
- New tests run `50691789083` and MySQL run `50691789092` were pending immediately after the final repair. Their exact-head conclusions must be polled; no pass is yet claimed.
- Security audit success at `66e95d3...` does not validate the later repair commits. Keep merge blocked until exact-head security, SQLite/quality, MySQL and migration rollback/reapply checks complete.


## Current test candidate and Windows/WAMP review guide — 2026-12-20

- Feature branch HEAD (documentation included): `28f6e61ba032dadb6e78f43bb1bc2bebd8d5b2b8`.
- Exact application/test SHA under final CI: `c0e2780c25c9d00f3ffd51429569e3c12aa8bf8e`. Subsequent branch commit `28f6e61...` adds only the local acceptance document.
- Final review fixes after the previous test attempt:
  - `7157a0c7479c77f500b603a0099bec75a95c4024`: explicit ISO Monday boundary for XP award cap calculations.
  - `0d08b1e27e26ab9a52d5fc7bcc6b5b3c4bf988d3`: Europe/Berlin test clocks for timezone-boundary and streak regressions.
  - `38d5587b44f2313b8c8171c3aeda379206a2edf2`: test-only daily XP cap adjustment for the 700 XP avatar unlock scenario.
  - `f6fa483f032ac107c14bba2a8856cb154be87ad1`: align profile weekly XP counter with the same explicit Monday boundary.
  - `452b7a2ad1ef16a0c033986e2d4dcbea93c5f960`: document the server avatar catalog return shape.
  - `c0e2780c25c9d00f3ffd51429569e3c12aa8bf8e`: sort ProfileController service imports.
- Added `docs/checkpoints/LENYA_CLUB_LOCAL_ACCEPTANCE.md`: safe checkout steps, non-destructive DB backup/migration guidance, Windows/WAMP commands, module-by-module manual checks, two-user privacy checks, and responsive/accessibility acceptance.
- Exact CI for `c0e2780...`:
  - tests run `50692011048`: IN PROGRESS at last poll; SQLite PHPUnit and quality/frontend/build conclusions are not yet available.
  - operations-mysql run `50692011008`: IN PROGRESS at last poll; MySQL migrations were running and the Laravel suite/rollback-reapply steps were pending.
  - security-audit run `50692011143`: SUCCESS.
  - Earlier tests run `50691782813` on `7157a0...` was cancelled after the subsequent pushes; it is not evidence of a test result for the latest SHA.
- Local PHP, TypeScript, build or browser tests have not been executed from this GitHub-only environment. Windows/WAMP acceptance remains owner-side.
- Latest observed refs: development `487e0ba6bc1a554d7523a246e6564c0a74234757`; main `0339f608ea3055254128e7008210a1311838a14d`.
- Feature vs development remains highly diverged (73 commits ahead / 1,731 behind, merge base `4abfec3d804688cd7e00721346ae2904976e0114`, 65 changed paths). Development already contains the baseline Club port. Do not merge this old branch wholesale; integrate only reviewed deltas onto a fresh development-based review branch when authorized.
- No PR, merge, rebase or cherry-pick was performed. Development and main were not modified by this task; main remains untouched.
- Next: poll runs `50692011048`, `50692011008`, and `50692011143` against exact SHA `c0e2780...`; fix any remaining exact-head failures, record final results in both checkpoint files, then use the local acceptance guide. Do not mark merge-ready until all CI stages and owner-side local acceptance are done.


## Final activity-streak fixture follow-up — 2026-12-20

- Exact SQLite run `50692011048` on SHA `c0e2780c25c9d00f3ffd51429569e3c12aa8bf8e`: 1,474 tests, 13,298 assertions, 13 skipped, 1 failure. The only failure was `LenyaClubExperienceTest::test_activity_streak_uses_local_calendar_days` (expected 2, actual 1). The daily/weekly XP-boundary, avatar-lock and all other PHPUnit assertions passed in this run.
- Root of the remaining failure was the synthetic streak fixture mixing a local-time Carbon test clock and near-midnight raw timestamp strings. The fixture was made deterministic with two consecutive midday activity timestamps, then the test clock was pinned to UTC to match the application's default DB datetime casting:
  - `23a8ead2adb0fc5fc6bad2496ff8a79e0d2bf4f5`: midday fixture values.
  - `6d63b483687f60e55c4d2add478b2f9ef820219c`: UTC test clock.
- Current code/test SHA: `6d63b483687f60e55c4d2add478b2f9ef820219c`.
- Exact-head security audit on `6d63b48...`: SUCCESS, run `50692420400`.
- Exact-head tests run `50692420427`: PENDING at last poll.
- Exact-head MySQL run `50692420370`: IN PROGRESS at last poll, still initializing MySQL containers. No migration/suite/rollback success is claimed yet.
- A tests run for immediately prior fixture SHA `23a8ead...` remained in progress at last poll; its result is not used as final evidence for `6d63b48...`.
- Next: poll exact SHA `6d63b48...` tests and MySQL runs. If the streak test still fails, inspect the final database-cast/timezone values rather than weakening the assertion. Do not mark the candidate merge-ready until exact-head quality, full MySQL and migration rollback/reapply all pass.


## XP streak immutable-date bug — 2026-12-20

- The SQLite run for fixture SHA `23a8ead2adb0fc5fc6bad2496ff8a79e0d2bf4f5` also failed only `LenyaClubExperienceTest::test_activity_streak_uses_local_calendar_days` (1,474 tests, 13,298 assertions, 13 skipped, 1 failure). Changing the fixture timestamps alone did not resolve it.
- Root cause was confirmed in `AppServiceProvider::configureDefaults()`: the application globally calls `Date::use(CarbonImmutable::class)`. In `LenyaClubExperienceService::activityStreakDays()`, two calls to `$expected->subDay()` ignored the immutable return value, so the expected date never advanced and a two-day streak was counted as one.
- Fixed both cursor steps by assigning the returned immutable dates: `$expected = $expected->subDay();`.
- Fix commit / exact latest application-test SHA: `bba4c9ac8828c8049ac876e1a0f95cdf43e1fb41`.
- Exact-head CI for `bba4c9a...`: tests run `50692734819` PENDING, MySQL run `50692734814` PENDING, security run `50692734833` QUEUED at last poll.
- The previous exact-head `6d63b48...` workflows were still running/pending; their outcome will not replace the required bba4c9a exact-head checks.
- Next: wait for exact-head SQLite/quality, MySQL 8.4 full suite and rollback/reapply, plus security. The streak test stays at expected 2; do not weaken the assertion.


## Static formatter repair and refreshed exact-head CI — 2026-12-20

- Code/test commit `bba4c9ac8828c8049ac876e1a0f95cdf43e1fb41` fixed the immutable-date XP streak cursor, and its SQLite pipeline confirmed full PHPUnit, receipt integrity, workflow regression and migration rollback/reapply all succeeded.
- That same run failed only the static changed-PHP formatter check for `app/Services/LenyaClub/LenyaClubExperienceService.php`; later OpenAPI/frontend/build stages were skipped.
- Applied the exact repository formatter changes to the service (Carbon import, spacing, Monday constant import reference and method formatting), without changing behavior.
- Latest application/test SHA: `f6db959787a332e023f4301ee6d339b7f9930ca1`.
- Exact-head workflows for `f6db959...`: tests `50693114232` queued; security-audit `50693114240` queued; operations-mysql `50693114226` pending at the last poll.
- Earlier security on bba succeeded, but current f6 security must complete before claiming a current-head result.
- MySQL run `50692734814` on bba passed migrations and was running the full Laravel suite; it is not exact-head f6 evidence.
- Next: verify current f6 SQLite full suite, static quality, OpenAPI, frontend contracts, build, separate loyalty regressions, security, MySQL migrations/full suite/rollback-reapply. Fix only any evidence-backed current-head failure.


## Second exact Pint correction — 2026-12-20

- The f6 exact-head tests run `50693114232` confirmed full SQLite PHPUnit, receipt integrity, workflow regression and SQLite migration rollback/reapply all succeeded, but static quality still reported two formatting differences in `LenyaClubExperienceService.php`:
  - required a blank line before the idempotent `return $existing`.
  - required the imported `Carbon::MONDAY` reference instead of the fully qualified class name at both ISO week boundaries.
- Both exact formatter differences are fixed in `6fc55e0275e3106688cf5bcc319332989d950126`. No business logic changed in this formatting-only repair.
- Fresh exact-head CI for `6fc55e...`: tests `50693464478` QUEUED; security `50693464584` QUEUED; operations-mysql `50693464455` PENDING.
- f6 MySQL run `50693114226` had passed migrations and was still running the full Laravel suite; new exact-head MySQL run is required for final evidence.
- Next: require Pint, OpenAPI lint, frontend contracts, Vite build, SQLite loyalty regressions, full MySQL suite and MySQL rollback/reapply to complete successfully before calling the candidate validated.
