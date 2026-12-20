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
