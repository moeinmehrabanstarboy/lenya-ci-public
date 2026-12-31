# Lenya Club — Complete Experience Implementation Checkpoint

## 1. وضعیت Git و نقطه بازیابی

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-club-complete-experience`
- Base commit from `origin/development`: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`
- Current branch HEAD before this checkpoint commit: `f533b292821c6465e13d8a311258d09dfaf422a8`
- `origin/development`: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a` (unchanged)
- `main` (read-only): `0339f608ea3055254128e7008210a1311838a14d` (unchanged)
- Feature branch is 3 commits ahead of development and 0 behind at this checkpoint.
- No local clone/working tree is mounted; changes are committed through the connected GitHub repository interface. Direct container GitHub DNS access is unavailable.
- No PR created, no merge/rebase/cherry-pick/force push/reset, and no change to `main` or `development`.

## 2. نقشه وضع موجود — قابلیت‌های موجود

- Existing Club routes/pages: dashboard, games (inventory/financial), Flame Lab, QR, Poster Studio and Club administration. Reuse these; do not duplicate the shell/sidebar.
- Existing XP models/services: `LenyaClubXpLedger`, `LenyaClubLevel`, `LenyaClubBadge`, `LenyaClubUserBadge`, `LenyaClubExperienceService`, `LenyaClubAchievementService`.
- Existing game engine: `LenyaClubGameScenario`, `LenyaClubGameAttempt`, `LenyaClubGameService`; content is currently single-question and no explicit scenario/ruleset version is persisted.
- Existing platform mission/reward infrastructure: `PlatformMission`, `UserMissionProgress`, `PlatformMissionAuditEvent`, `UserPointsLedger`, `PointsLedgerService`, `PlatformReward`, `RewardRedemption`, `SubscriptionRewardGrant`.
- The three point systems remain separate: Club XP, Platform Mission Points, and per-Workspace Loyalty.
- `MissionEvaluator` presently verifies registration, email verification, profile completion and Personal Workspace provisioning. QR, Poster, game completion and meaningful-day events are not yet in its whitelist.
- Existing admin endpoints are protected by `EnsureGrowthPlatformAdmin`; preserve those permissions and audit rules.
- Existing Club checkpoint and WAMP checklist are `docs/checkpoints/LENYA_CLUB.md` and `docs/checkpoints/LENYA_CLUB_LOCAL_ACCEPTANCE.md`.

## 3. Implemented in this mission

### Stage 0 — source map
- Inspected current development refs, feature branch existence, prior Club checkpoint, routes, controllers, models, services, migrations, pages, admin surfaces and tests.
- Created the dedicated feature branch from exact `origin/development` HEAD.

### Stage 4 — reward lifecycle (backend + first user flow)
- Extended `RewardRedemptionService` to issue `active`, `scheduled`, or `voucher` redemptions scoped only to the user's Personal Tenant.
- Existing Personal Start subscription with an end date: reward is scheduled after that period, for its full duration.
- Higher/equal other Personal plan: reward is retained as a voucher; the current subscription remains untouched.
- A voucher can only be activated through an explicit authenticated user action; activation does not debit points a second time.
- Scheduled grants are re-evaluated at their due time. If eligibility changed to a higher plan, the grant becomes a voucher; if the Personal Start period was extended, the scheduled grant is moved to the new boundary.
- Added immutable duration snapshot, effective activation timestamps, and activation timestamp while retaining legacy non-null timestamps for compatibility.
- Entitlement resolution now uses effective grant dates; expiry still never changes the base subscription.
- Added scheduler command for due scheduled grants and registered activation/expiry schedules.
- Added authenticated voucher-activation route and mission wallet UI status/action.
- Updated reward test fixture to use actual catalog code `start` instead of historical `business`.

## 4. Changes/files and migrations

Feature implementation commits:
- `2b697d578f0ec1c857a4d2a77feb7a39200b9e1c` — source map and checkpoints.
- `9d289f1577dada85885c51ddc96a129ad3f113a1` — scheduled/voucher grant lifecycle services, model, migration, command and scheduler.
- `f533b292821c6465e13d8a311258d09dfaf422a8` — activation endpoint, user UI and reward regression test updates.

Files changed:
- `app/Services/PlatformMissions/RewardRedemptionService.php`
- `app/Models/SubscriptionRewardGrant.php`
- `app/Services/Subscriptions/EntitlementService.php`
- `app/Console/Commands/ExpirePlatformRewardGrants.php`
- `app/Console/Commands/ActivateScheduledPlatformRewardGrants.php` (new)
- `database/migrations/2026_12_30_160000_extend_subscription_reward_grant_lifecycle.php` (new additive migration)
- `routes/console.php`
- `routes/web.php`
- `app/Http/Controllers/PlatformMissionsController.php`
- `resources/js/pages/missions/index.tsx`
- `tests/Feature/PlatformMissions/RewardRedemptionServiceTest.php`
- Checkpoint files.

Migration adds nullable `effective_starts_at`, `effective_ends_at`, `activated_at`, and `duration_days_snapshot`; backfills legacy grants and preserves their entitlement/quota snapshots. Down migration refuses rollback while scheduled grants or vouchers exist.

## 5. Tests and validation evidence

- Added/updated tests for Start extension scheduling, actual activation after the existing period, higher Personal plan voucher retention and explicit activation, isolated higher commercial Tenant, sequential grant scheduling, idempotency and existing grant snapshot/expiry behavior.
- GitHub Actions push run for application commit `f533b292821c6465e13d8a311258d09dfaf422a8`:
  - `tests`: workflow run `52868532669`, pending at last observation; no test result is claimed.
  - `security-audit`: workflow run `52868532717`, in progress at last observation; no pass/fail result yet.
- No local PHP/Pest, migration, Node, TypeScript, or production build could be run in this environment. No local checkout or runtime exists here.
- Historical CI results in older Club checkpoints do not validate this branch's current commits.

## 6. Milestones and remaining work

- Stage 0 architecture map: completed.
- Stage 1 layout/sidebar: existing recent development implementation found; branch-level full acceptance remains pending.
- Stage 2 XP/levels/badges: core is present; test event sources, concurrency and profile completeness.
- Stage 3 missions: core is present; still implement campaign `start-30d-route-v1`, 1000-point main route, optional 1300-point mission budget, server-verified QR/poster/game events, meaningful-day activity, and proven legacy backfill.
- Stage 4 reward lifecycle: initial backend and user flow implemented; exact-head automated tests/security and edge-case review pending. Add reward-specific admin setup/configuration for `start-30d-route-v1`.
- Stage 5 common game engine: persist scenario/ruleset versions and implement multi-step/resumable attempts.
- Stages 6–8 games and mission integration: validate existing finance/inventory content and connect successful persisted completions to server events.
- Stage 9 Flame/QR/Poster: audit save success hooks and mission integration.
- Stage 10 admin: campaign/route configuration, game version, reporting and audits.
- Stages 11–13 UI quality, security, acceptance tests and handoff: pending.

## 7. Key decisions/risks

1. Personal Tenant only for prize eligibility; another commercial Tenant must not change or block a personal reward.
2. The base subscription is never downgraded or overwritten by a temporary reward.
3. Voucher and scheduled grants must remain durably linked to redemption and keep immutable entitlement/quota/duration snapshots.
4. Do not expire a scheduled grant before its activation worker processes the due start; expiration applies to active grants only.
5. No payment, auto-renewal, real financial transaction or external publication is introduced.
6. No fabricated events/backfill: every credit must reference a verifiable source.
7. No PR, merge, public release or edit to main/development without explicit permission.

## 8. Next exact actions

1. Poll workflow runs `52868532669` and `52868532717`; fix only proven failures and update this checkpoint.
2. Run/review reward lifecycle tests and MySQL/SQLite migration behavior on exact branch head.
3. Continue Stage 3: define `start-30d-route-v1` campaign using 1000 required and 1300 maximum points; verify existing plan code `start` and current subscription model before seeding.
4. Continue game engine versioning and server event integration without duplicating existing Club systems.
