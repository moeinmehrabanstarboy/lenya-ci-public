# Lenya Club — Complete Experience Implementation Checkpoint

## 1. نقطه بازیابی Git

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Dedicated branch: `feature/lenya-club-complete-experience`
- Base: `origin/development` at `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`
- Application HEAD before this checkpoint commit: `e12e0090188258090fb25447c273a6fc5908bc4e`
- Current branch comparison: 12 commits ahead, 0 behind `development`.
- `origin/development`: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a` (read-only; unchanged).
- `main`: `0339f608ea3055254128e7008210a1311838a14d` (read-only; unchanged).
- No local checkout/runtime is mounted in this execution; edits were committed through the GitHub repository connector. Local PHP/Node commands were not run.
- No PR created; no merge, rebase, cherry-pick, force push, reset, cleanup or external release. No write to `main` or `development`.

## 2. نقشه معماری موجود

### Club profile, XP and badges
- User-level XP/levels/badges already exist and are user-scoped: `LenyaClubXpLedger`, `LenyaClubLevel`, `LenyaClubBadge`, `LenyaClubUserBadge`, `LenyaClubExperienceService`, `LenyaClubAchievementService`.
- Preserve existing idempotency, caps, level calculations and award provenance.
- Existing Visi avatar selection and unlock logic remains in the profile/avatar flow.

### Games
- Existing game controller/service/models support current `financial` and `inventory` games and successful-answer server validation.
- Current attempt model remains a single-answer attempt. Scenario/ruleset version snapshots and multi-step state are not yet implemented.
- Current scenarios are persisted and reusable; do not replace their catalog.

### Platform missions and rewards
- Existing `PlatformMission`, `UserMissionProgress`, `PlatformMissionAuditEvent`, `UserPointsLedger`, `PointsLedgerService`, `PlatformReward`, `RewardRedemption`, and `SubscriptionRewardGrant` are reused.
- Platform Mission Points remain separate from Club XP and per-Workspace Loyalty.
- Existing admin pages/routes remain behind `EnsureGrowthPlatformAdmin`. Event keys are now bound to `MissionEvaluator::EVENT_KEYS`; no free-form event name can be saved.
- Existing mission/reward page is reused and additionally exposed under `/club/missions`.

### Flame / QR / Poster
- Existing Flame Lab, QR and Poster persistence/pages are reused. QR/Poster save events are emitted only after persisted records are created.
- Flame usage remains governed by the existing service/quotas; no AI key is exposed.

## 3. Implemented in this mission

### Stage 0 — repository map
- Read the dedicated branch state, development/main refs, prior Club checkpoint, routes, controllers, models, migrations, tests and admin surfaces.
- Created the feature branch from exact `origin/development` HEAD.
- Confirmed that existing Club capabilities should be extended, not rebuilt.

### Stage 3 — campaign and verified mission activity (partial but substantial)
- Seeded `start-30d-route-v1`: 12 event missions, 1300 total possible Platform Mission Points, 1000-point redemption goal, one `start` plan reward, 30 days, max one redemption per user.
- Main milestones: email verified (100), profile completed (100), interactive guide (100), financial game (150), inventory game (150), QR saved (100), Poster saved (100); business profile and first real module activity are conditional/optional. Three meaningful days (150), feedback (50), and an extra successful scenario (100) provide optional completion paths.
- The route contains no registration-only award, no purchase requirement, no daily-login streak and no progress reset for pauses.
- Added server-verified activity recording for persisted QR, Poster, successful game, structured feedback and owned business Workspace profile events.
- Added audit-backed first-module activity based on existing `user_activity_events` records from allowed module prefixes.
- Added distinct local calendar-day activity evidence; the 3-day mission checks distinct dates, not consecutive dates.
- Added the extra-scenario rule: at least three distinct successful game attempts must exist before the optional generic game mission can complete.
- Added repeatable legacy-account backfill command for persisted email-verification and complete-profile facts only. It never awards for registration alone and relies on evaluator/ledger idempotency.
- Added campaign progress/goal UI and a `/club/missions` alias to the existing platform mission/reward page.

### Interactive learning guide
- Added `/club/guide`, linked from the Club dashboard.
- The three answers are checked server-side; client-supplied completion flags and reward values are not accepted.
- Completion is stored per User and guide version; retries return the same persisted record and do not mint duplicate mission points.
- Educational examples use simulation-only numbers and do not perform transactions.

### Stage 4 — Start reward lifecycle (backend and UI)
- `RewardRedemptionService` supports `active`, `scheduled`, and `voucher` states.
- Personal Start already active with a period end: schedule reward after existing period for the full duration.
- Higher/equal Personal plan: preserve a voucher; no plan downgrade or overwrite. Activation is a later explicit user action.
- Eligibility checks use only the user's Personal Tenant; other commercial Tenants remain untouched.
- Added immutable entitlement/quota/duration snapshots, effective timestamps, due-grant activation command, scheduled expiry integration and user-facing voucher activation.
- Grant activation/expiry changes temporary grant state only, never a base subscription, payment or automatic renewal.

## 4. Commits and changed files

Application commits:
- `2b697d578f0ec1c857a4d2a77feb7a39200b9e1c` — source map/checkpoints.
- `9d289f1577dada85885c51ddc96a129ad3f113a1` — reward grant lifecycle and additive migration.
- `f533b292821c6465e13d8a311258d09dfaf422a8` — activation route/UI/tests.
- `1ea54ef437198dca0ec66e975d568cdff460505a` — initial verified activity recorders.
- `4b4303444b4caf10b0b4d352affc1d00b553da4e` — server-verified events, audit and save integrations.
- `5da5a36daac4e2ef0a272d73bcd304a1ab683779` — campaign seed, XP migration field and guide-completion table.
- `a0d6a5d53caf0f69c620dd63b697cd908e433647` — interactive guide UI/API and evaluator.
- `7321250e39193197c90cb64e9a89d4b211d51d16` — campaign/guide/activity tests.
- `ad6fe21a627c0669b527231de2ca5f44ae5d339f` — explicit timezone date test fix.
- `e6976b51ed9433f548231428c7a95783112b94f2` — campaign goal/progress UI and Club mission alias.
- `e12e0090188258090fb25447c273a6fc5908bc4e` — legacy verified-state backfill and product architecture doc.

Files changed include:
- Reward services/models/entitlement and expiry/activation commands.
- Platform mission evaluator/activity recorder/legacy backfill command.
- QR, Poster, game, user activity, feedback, workspace-create and mission controllers/services.
- Club learning guide controller/service/page and Club dashboard.
- Mission/reward routes and mission/campaign UI.
- Additive migrations:
  - `2026_12_30_160000_extend_subscription_reward_grant_lifecycle.php`
  - `2026_12_30_161000_create_platform_mission_activity_days_table.php`
  - `2026_12_30_162000_seed_start_30d_club_campaign.php`
- Tests added/updated under `tests/Feature/LenyaClub` and `tests/Feature/PlatformMissions`.
- Product architecture: `docs/product/lenya-club-complete-experience.md`.

## 5. Test and CI evidence

- Added feature tests for scheduled Start extension, Personal high-tier voucher retention/activation, separation from other commercial Tenant, learning-guide answer validation/idempotency, QR ownership, 3 non-consecutive meaningful days, campaign point totals and verified legacy backfill.
- GitHub Actions currently observed on exact application HEAD `e12e0090188258090fb25447c273a6fc5908bc4e`:
  - Tests: run `52870237246`, status pending (no pass/fail result).
  - MySQL operations: run `52870237247`, in progress (no result).
  - Dependency security audit: run `52870237226`, in progress (no result).
- No PHP/Pest, SQLite migration, MySQL migration, TypeScript, frontend-contract or production-build command was executed locally.
- Do not mark CI or tests passed until the actual run conclusion is observed.

## 6. Milestone status

- Stage 0 — source map: completed.
- Stage 1 — Club shell/profile: existing single-sidebar integration is present on base; branch UI regression/browser acceptance remains pending.
- Stage 2 — XP/levels/badges: existing implementation is reused; exact-head concurrency/event regression validation remains pending.
- Stage 3 — missions/campaign: campaign, server events, 3-date activity, guide and backfill are implemented; manual/daily/weekly mission behavior, admin reports and broad acceptance still need review.
- Stage 4 — Start reward: backend lifecycle and first user flow implemented; exact-head automated verification pending.
- Stage 5 — shared game engine: not started; versions/snapshots and resumable multi-step attempts remain.
- Stages 6–8 — financial/inventory content and mission integration: existing content reused and success events connected; validate game pedagogy and scenario-engine changes after Stage 5.
- Stage 9 — Flame/QR/Poster: QR/Poster events connected; Flame mission integration and exact success/test audit pending.
- Stage 10 — admin: current admin authorization/configuration reused; campaign reporting/management completeness pending.
- Stage 11 — UI/accessibility: campaign progress and learning-guide UI exist; RTL/LTR, mobile, screen-reader and reduced-motion browser checks pending.
- Stage 12 — security/CI/acceptance: pending exact-head results.
- Stage 13 — docs/handoff: architecture document added; final documentation/checkpoint and handoff pending.

## 7. Decisions and known risks

1. Campaign goal is 1000 Platform Mission Points; maximum earnable total is 1300. Optional tasks are labelled and may be skipped when unavailable.
2. 3 meaningful days are non-consecutive calendar dates, not a login streak.
3. Backfill awards only verifiable email/profile state; it does not fabricate event rows or award registration points.
4. Club XP, Platform Mission Points and Workspace Loyalty remain separate.
5. Temporary Start grants never downgrade or rewrite the Personal Tenant base subscription; other commercial Tenants are out of scope.
6. No payment capture, auto-renewal or actual financial transaction is part of Club activities.
7. Engine currently remains single-answer until scenario/ruleset versioning and multi-step attempt persistence are implemented and tested.
8. No PR, merge or public release is authorized.

## 8. Next exact actions

1. Poll CI run IDs `52870237246`, `52870237247`, `52870237226`; fix only actual failures.
2. Review grant service migration/transactions on MySQL and SQLite and exact-head test results.
3. Continue Stage 5: add immutable scenario/ruleset version snapshots and resumable multi-step attempt data to the existing game engine.
4. Add migration, service/controller/UI and tests for multi-step progression before publishing more game content.
5. Update checkpoint again after the game-engine stage and record exact CI/format/build results.
