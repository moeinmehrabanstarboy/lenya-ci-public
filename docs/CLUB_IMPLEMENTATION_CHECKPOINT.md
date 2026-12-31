# Lenya Club — Complete Experience Implementation Checkpoint

## 1. وضعیت Git و نقطه بازیابی

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-club-complete-experience`
- Base commit from `origin/development`: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`
- Base tree: `3c70128f97d80aea3ea9911867a8bc8e60c2ca4d`
- Current checkpoint commit before this update: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`
- `origin/development` at inspection: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`
- `main` at inspection (read-only): `0339f608ea3055254128e7008210a1311838a14d`
- Branch existence check: the requested feature branch did not exist before this task; it was created from the exact development SHA above.
- Branch sync: feature branch started equal to development; no divergence at creation.
- Working tree: no local checkout is mounted in this execution environment. The public GitHub repository was inspected through the connected GitHub integration. A direct local `git ls-remote` attempt failed because DNS/network access to github.com is unavailable in the container.
- PR state: no PR for this feature branch was found. No PR was created.
- Main/development: read-only inspection only; no changes, commits, merges, rebases, cherry-picks, or resets performed on either branch.

## 2. نقشه وضع موجود — امکانات موجود و قابل استفاده مجدد

### Club و تجربه کاربر
- Entry route: `GET /club` through `LenyaClubController`.
- Existing authenticated routes include `/club`, `/club/games`, `/club/games/{game}`, attempt start/show/submit, `/club/flame`, `/club/qr`, and `/club/posters`.
- Existing pages include `resources/js/pages/club/index.tsx`, `games/*`, `flame/index.tsx`, `qr/index.tsx`, and `poster/index.tsx`.
- Existing dashboard, global app shell and navigation have recent Club-specific regression fixes. The recent development commits include `928f42bd` (prevent duplicate application sidebar), `720b61ba` (duplicate-layout regression contract), `377d9105` (test parsing correction), `a424437b` (repository formatting), and `0304f2c8` (sidebar validation checkpoint). Preserve this work.
- Existing local acceptance notes: `docs/checkpoints/LENYA_CLUB_LOCAL_ACCEPTANCE.md`.

### Club XP، سطح و نشان
- Existing models: `LenyaClubXpLedger`, `LenyaClubLevel`, `LenyaClubBadge`, `LenyaClubUserBadge`.
- `LenyaClubExperienceService` owns the user XP ledger, idempotency key handling, per-day/per-week caps, profile level calculations and history.
- `LenyaClubAchievementService` evaluates user metrics and awards badges once per user/badge pair.
- Existing Feature tests include `LenyaClubExperienceTest` and `LenyaClubAchievementsTest`.
- Current profile data is user-scoped through User + XP ledger + badge awards. An explicit aggregate Club Profile entity/table was not found in the model inventory; decide whether it is actually needed before adding another persistence model.

### بازی‌ها
- Existing shared game service: `LenyaClubGameService`.
- Existing models: `LenyaClubGameScenario` and `LenyaClubGameAttempt`.
- Current catalog exposes two game keys: `inventory` and `financial`.
- Existing scenarios contain one question/options/correct option/explanation and XP reward. Attempts contain user, scenario, game, period, answer, correctness, score, XP and timestamps.
- Game routes and feature tests already cover catalog, scenario display, attempt start, answer submission, ownership and repeat behavior.
- Confirmed gap: current schema does not persist a scenario content version or scoring-rules version, and the attempt structure is a single-answer attempt rather than a resumable multi-step session. Do not publish future games until the common engine is extended and tested.

### Platform Missions و تفکیک امتیازها
- Existing platform mission models: `PlatformMission`, `UserMissionProgress`, `PlatformMissionAuditEvent`.
- Existing platform points/rewards models: `UserPointsLedger`, `PlatformReward`, `RewardRedemption`, `SubscriptionRewardGrant`.
- `PointsLedgerService` owns Platform Mission Points, separate from `LenyaClubXpLedger` and Club XP.
- Workspace Loyalty is a separate area and is not reused by Club XP or Platform Mission Points.
- `MissionEvaluator` currently whitelists four server-verified events: registration, email verification, profile completion and Personal Workspace provisioning. Those automatic missions are one-time.
- Manual mission submission/review, point expiry, append-only ledger operations, audit events, and mission/reward admin endpoints already exist.
- Confirmed gap: the required `start-30d-route-v1` campaign and its mission definitions were not found in the inspected source tree/code search. No dedicated Club campaign aggregate/model was found. QR save, Poster save, game completion and meaningful-day activity are not in the evaluator's current event whitelist.

### جایزه و Entitlement
- `RewardRedemptionService` currently creates a grant immediately with `status=active`, `starts_at=now`, and an end date based on reward duration.
- It locks the user/reward/personal subscription, uses an idempotency key, debits Platform Mission Points inside the transaction, snapshots plan entitlements and quota values, and audits the redemption.
- The current service rejects redemption if the Personal Tenant already has a plan at the target level or higher, and rejects overlapping active grants.
- `EntitlementService` merges active reward grants with the base subscription for the active Tenant; it uses immutable entitlement/quota snapshots and does not overwrite the base subscription.
- The grant expiry command marks finished grants/redemptions expired without modifying base subscriptions.
- Confirmed gap: no scheduled grant or durable voucher state is supported. The current implementation therefore does not satisfy the required queue-after-current-Start behavior or voucher preservation while a higher Personal plan is active. This is a priority implementation item. A higher-tier Workspace in another Tenant must never be read or altered by this flow.

### Flame، QR و Poster
- Existing controllers/models/services and pages were found for Flame Lab usage/quota, personal QR codes, and personal poster output/templates.
- Tool success must be emitted only after the corresponding persisted save/export succeeds. Audit the actual save path before connecting mission events.
- Existing tests include Flame Lab, QR tool, and Poster Studio feature coverage.

### مدیریت
- Club management routes are inside the existing authenticated `EnsureGrowthPlatformAdmin` group in `routes/growth.php`.
- Existing Club admin endpoints manage levels, XP settings, badges, game scenarios and poster templates.
- Existing Platform Missions admin endpoints manage missions, reviews, user points and rewards.
- Keep existing authorization middleware and audit logging. No permission widening is authorized.

## 3. Migration inventory observed

Existing Club-related migrations include:
- `2026_12_20_120000_create_lenya_club_experience_tables.php`
- `2026_12_20_204000_create_lenya_club_game_tables.php`
- `2026_12_20_210000_create_lenya_club_qr_codes_table.php`
- `2026_12_20_220000_create_lenya_club_poster_tables.php`
- `2026_12_20_230000_seed_lenya_club_tool_settings.php`
- `2026_12_20_240000_create_lenya_club_flame_usage_table.php`
- `2026_12_20_250000_seed_lenya_club_game_settings.php`
- `2026_12_20_260000_create_lenya_club_badges_tables.php`
- Platform mission/reward migration `2026_12_17_180000_create_platform_missions_and_rewards_tables.php`
- Grant table repair migration `2026_12_18_000100_repair_missing_subscription_reward_grants_table.php`
- Grant quota snapshot/immutability migration `2026_12_24_000400_add_quota_snapshots_to_subscription_reward_grants.php`

No migration has been added by this task yet. All future schema changes must be additive, guarded where appropriate, preserve existing grant/ledger evidence, and be exercised on the database engines supported by CI. Never use destructive database reset commands.

## 4. Commit history and file state

- Last baseline commit before this feature work: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`.
- Last commit in the branch after creating the first checkpoint is recorded in the Git ref; update this section after each commit.
- New files before this checkpoint update: none.
- Changed files before this checkpoint update: none.
- New migration files before this checkpoint update: none.
- This checkpoint update introduces `docs/CLUB_IMPLEMENTATION_CHECKPOINT.md` and appends the companion branch-start note to `docs/DEVELOPMENT_CHECKPOINT.md`.
- Secrets/tokens/credentials are not stored in this document.

## 5. Test and CI evidence

- Prior Club checkpoint `docs/checkpoints/LENYA_CLUB.md` records successful CI on older commit `ec988735c8f012b1c37bc9fcf5fcbe6e9aac48f4`; that evidence is historical and does not validate the present HEAD `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`.
- The present baseline HEAD had no GitHub Actions push runs returned by the workflow-run lookup at inspection time.
- No local PHP, Laravel, Node, TypeScript, build, or browser tests have been executed in this environment. The repository is not locally mounted and outbound DNS to GitHub is unavailable; do not represent any test as passed.
- Tests to run as implementation proceeds: `php artisan test --filter=LenyaClub`, focused PlatformMissions reward/mission tests, `npm run test:frontend:contracts`, `npm run types:check`, and `npm run build`, plus exact-head CI/SQLite/MySQL/security/browser workflows where available. Confirm actual script names in the current package/composer manifests before execution.

## 6. مرحله‌ها و کار نیمه‌تمام

- Stage 0 — initial source/Git architecture map: completed for the Club routes, current domain models/services, migrations, test inventory, admin surfaces, and the current reward limitations.
- Stage 1 — stabilize Club profile/layout: recent duplicate-sidebar fix exists on baseline; exact current branch regression test/CI and full page shell audit remain pending.
- Stage 2 — XP/levels/badges: core services exist; verify event origin, concurrency/idempotency tests and user profile coverage.
- Stage 3 — missions: existing platform mission infrastructure exists; campaign grouping, Start route mission definitions, server events, legacy backfill and meaningful-day logic remain incomplete or unverified.
- Stage 4 — Start reward: scheduled Start extension and high-tier voucher flow are confirmed gaps; begin with domain/status design and regression tests before implementation.
- Stage 5 — shared game engine: scenario/ruleset versioning, multi-step progression and durable resume remain gaps.
- Stages 6–10 — game content/event integration/Flame/QR/Poster/admin: reuse current features; verify and fill only concrete gaps.
- Stages 11–13 — UI/accessibility, security/regression, docs and final handoff: pending.

## 7. تصمیم‌های فنی و ریسک‌ها

1. Keep Club XP, Platform Mission Points and Workspace Loyalty fully separate.
2. Reward eligibility is resolved against the user's verified Personal Tenant only; never inspect or mutate a separate commercial Tenant's subscription.
3. Do not reduce a current plan. A reward for a higher Personal plan must become a durable voucher, not a downgrade or failed redemption.
4. Keep entitlement and quota snapshots immutable. Future activation/expiration must update grant/redemption lifecycle state only.
5. No fake event/backfill records. Backfill must reference verifiable existing source state and be idempotent.
6. No direct production payment, subscription renewal or recurring charge is part of this prize.
7. Do not merge branches, create a PR, publish, or change `main`/ `development` without explicit authorization.

## 8. اقدام بعدی دقیق

1. Complete the grant/redemption schema audit and define backward-compatible statuses/nullable schedule timestamps for scheduled or voucher grants.
2. Add regression tests for Personal Tenant free/Start/higher plan, separate higher commercial Workspace, existing active grant, duplicate and concurrent redemptions, and explicit activation.
3. Extend `RewardRedemptionService` and the grant lifecycle/Entitlement resolver so Start grants can be scheduled behind the existing Personal Start period and higher-plan rewards remain claimable vouchers without reducing any current plan.
4. Add the safe migration and command/endpoint/UI lifecycle only after the service behavior is covered. Re-run focused PHP tests and inspect exact-head CI.
