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
- Stage 5 — shared game engine: implementation completed on this branch (versioned scenario/ruleset snapshots, resumable multi-step attempts, idempotent/stale submit handling, final-step rewards); exact-head backend/MySQL CI pending.
- Stage 6 — financial content: cash-reserve decision and card-reader settlement reconciliation scenarios added with 3–4 verified steps each; educational-only amounts and no real payment action.
- Stage 7 — inventory content: confirmed-inbound reorder and perishable-stock/FEFO scenarios added with 3–4 verified steps each.
- Stage 8 — mission integration: completed game attempts remain connected to the type-specific and generic mission events; automated acceptance is pending.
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
7. Multi-step scenario/ruleset snapshots and resumable attempts are now implemented on this branch. Exact-head backend/MySQL CI is still pending, so the engine is not yet marked acceptance-complete.
8. No PR, merge or public release is authorized.

## 8. Next exact actions

1. Poll CI run IDs `52870237246`, `52870237247`, `52870237226`; fix only actual failures.
2. Review grant service migration/transactions on MySQL and SQLite and exact-head test results.
3. Continue Stage 5: add immutable scenario/ruleset version snapshots and resumable multi-step attempt data to the existing game engine.
4. Add migration, service/controller/UI and tests for multi-step progression before publishing more game content.
5. Update checkpoint again after the game-engine stage and record exact CI/format/build results.


## 9. Update — 2026-12-31 — Stage 5 delivered, verification pending

### Latest feature branch
- Current HEAD: `684ffecbca020dfe4fe4c28cea3be12f19950c74`.
- Relative to `development`: 28 commits ahead, 34 commits behind. The 34 newer development commits are in the Liquid Glass calendar workstream and were reviewed as read-only; no synchronization, merge or rebase was performed.
- `development`: `54cf249b9dc224f629bd1161842a4693dd1ee416` (unchanged by this branch work).
- `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- No PR, merge or public release was created.

### Stage 5 — versioned and resumable multi-step game engine
- Added migration `2026_12_30_163000_version_lenya_club_game_attempts.php` with scenario/ruleset version columns, per-attempt immutable snapshots, step index, response history and feedback.
- Existing single-answer scenarios are migrated to one-step snapshots for compatibility.
- `LenyaClubGameService` now snapshots scenario/ruleset content at attempt start; later admin edits cannot change an active attempt.
- Wrong answers remain in attempt history without advancing the step. Correct answers advance one step at a time; XP and mission completion occur only after the final correct step.
- Submit endpoint validates the expected step index. Replaying an identical recorded answer is idempotent; an old step request with a different answer is rejected.
- Scenario admin accepts 2–12 uniquely keyed steps, validates options/correct answers, and increments scenario/ruleset versions on content/rule edits. Existing attempts keep their stored snapshots. Omitting the steps field during an update preserves the existing step list.
- User UI displays step progress, retry feedback and explanations; form submission is bound to the step shown to the user.
- Added backend and frontend contract tests for snapshots, multi-step progression, wrong-answer retry, duplicate/stale submit behavior and versioned admin editing.

### Added educational scenario content
- Migration `2026_12_30_164000_seed_multi_step_club_game_scenarios.php` adds four original scenarios (not transactions):
  - Financial: cash reserve decision (3 steps).
  - Financial: card-reader settlement reconciliation (4 steps).
  - Inventory: reorder point with confirmed inbound stock (4 steps).
  - Inventory: excess stock nearing expiry / FEFO (3 steps).
- All scenarios use the existing financial and inventory game domains, carry server-owned answer keys and explanatory feedback, and provide no XP until the complete scenario is passed.
- The admin scenario-count contract was updated from 6 to 10; seed content correctness is covered by a feature test.
- Rollback refuses to delete the scenarios if a persisted attempt references them.

### Latest commits after the previous checkpoint
- `0884efd16d3b14d85fe3d6058cdcc8062224d856` — admin editor for multi-step scenarios.
- `fc45a9c781b365722406a6d4e61f1cd5630f377e` — user progress and retry UI.
- `ea5a3123bf6fe985fa7ca90d5df0f06fb65786f8` — version-edit and multi-step tests.
- `e542922ed255a6c5cebb7825a63b019e323c67f7` — admin update and step validation fixes.
- `b66ded0062f780c09ce3ac781023b9e0b005c442` — frontend contract wiring.
- `503d096ff70f874a11f51f435dca1230ee9b8215` — immutable snapshots and step preservation.
- `92d4bf2fde787aec959107fd31513f8d7fe0b813` — scenario editor layout normalization.
- `e1a9418715b7d6efaee6dee15cf9f070c8be6775` — stable XP assertions.
- `3214124b63c5ff2a1b1dab47987b3ced5cfd344e` — stale-step/idempotency protection.
- `f20ed9f39f58e1be78db44b14b550a2c36fbe15a` — step-index binding in the form and route.
- `f8cfa2140c3bf2686cbd2b968e7db6e381019ea8` — legacy single-step creation and omitted-step update fix.
- `6c415b1e581f35ea581744e9b4b4cc6f191ab748` — admin and frontend contract coverage.
- `684ffecbca020dfe4fe4c28cea3be12f19950c74` — four multi-step seed scenarios and feature-test count updates.

### Exact-head CI at `684ffecbca020dfe4fe4c28cea3be12f19950c74`
- Tests: run `52872503072`, pending.
- MySQL operations: run `52872504114`, pending.
- Dependency security audit: run `52872504559`, queued.
- Older run `52872182300` (tests, head `6c415b1...`) and `52872182165` (MySQL, same head) were still running when checked. Their results do not validate the newer HEAD.
- No local PHP/Pest, migration, TypeScript or production build commands were run in this environment. Do not report them as passed.

### Next actions
1. Poll exact-head CI run IDs above and retrieve failing job logs if a run fails.
2. Fix only confirmed failures and rerun on the resulting exact HEAD.
3. Continue the remaining Club content/admin/accessibility review after tests pass.
4. Revisit synchronization with current `development` only after a separate explicit instruction; do not merge/rebase this branch automatically.


## 10. Update — 2026-12-31 — Campaign administration and aggregate reporting

### Admin reporting delivered
- Extended `LenyaClubAdminController::index` with the `start-30d-route-v1` campaign report.
- Mission progress is aggregated using distinct user counts and server-stored `user_mission_progress` status; completion points are calculated from the campaign mission reward and completed progress rows.
- Reward redemption and temporary grant states are reported separately: active, scheduled, voucher and other.
- The admin page now displays total participants, participants with at least one completed campaign mission, points distributed toward the 1000-point goal, maximum campaign points, per-mission participants/completions/submissions, and reward/grant lifecycle counts.
- The report deliberately excludes usernames, emails and other user-identifying information.
- The admin feature test seeds two different campaign progress states and one active redemption, then asserts participant counts, points awarded and redemption status in the Inertia payload.
- Frontend contract asserts that the aggregate report is rendered and does not expose participant identity fields.

### Latest commits since the previous report
- `882513a189afa04a44a25e0f52a6cc55844fec98` — campaign and reward lifecycle report in Club admin.
- `bb889c23d6a875248b54a8816737e092d637bac2` — distinct per-mission participant aggregation and report feature test.
- `ff685215daeb767616fc7c63f1cf47ed76ab9e9f` — display all reward/grant lifecycle buckets and add frontend contract coverage.

### Current exact-head validation
- Feature HEAD: `ff685215daeb767616fc7c63f1cf47ed76ab9e9f`.
- Comparison to development: 34 commits ahead, 34 behind. The branch is not synchronized; no merge/rebase was performed.
- `development`: `54cf249b9dc224f629bd1161842a4693dd1ee416` (unchanged by this work).
- `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Latest Actions for the exact HEAD:
  - Tests: run `52934282595`, pending.
  - MySQL migration and operations: run `52934282610`, pending.
  - Security audit: run `52934282560`, queued.
- Previous security audit `52934182081` passed for the previous HEAD `bb889c23...`; it does not validate the new exact HEAD.
- No local runtime is available in this execution; no local PHP, MySQL/SQLite, TypeScript or frontend build command was run.
- No PR, merge or release was created.

### Next exact actions
1. Poll Actions IDs `52934282595`, `52934282610`, and `52934282560` on this exact HEAD.
2. If tests fail, inspect the failing quality job logs and fix only confirmed failures.
3. Continue the remaining Flame integration, badge/XP acceptance and accessibility review.
4. Do not synchronize with `development` or merge this branch without explicit authorization.

## 11. Update — 2026-12-31 — Ledger-backed campaign reporting and admin query optimization

### Delivered on the dedicated feature branch
- Implementation commit: `6ca008cbdcb773788abe63e0c6fb1409f6512ebb` (`fix(club-admin): read campaign awards from points ledger`).
- Start campaign `pointsAwarded` now comes from immutable `user_points_ledger` rows, scoped to the campaign mission IDs, `source_type=platform_mission`, `entry_type=mission_award`, and positive awards. Historical totals no longer change when an administrator edits a mission's current points reward.
- Added a feature regression fixture with a completed mission whose current configured reward is 100 points but whose actual ledger award is 75; the expected report is 75.
- Replaced per-row scenario-attempt and poster-template count queries with `withCount('attempts')` and `withCount('posters')`, removing two N+1 query patterns from the Club admin index.
- Extended the frontend source contract to guard the ledger aggregation and pre-counted relationship fields.
- No migrations or data changes were introduced.

### Current repository state at implementation commit
- Dedicated branch: `feature/lenya-club-complete-experience`.
- Feature HEAD: `6ca008cbdcb773788abe63e0c6fb1409f6512ebb`.
- Compared with read-only `development`: 38 commits ahead, 34 behind; no merge, rebase, cherry-pick or synchronization was performed.
- `origin/development`: `54cf249b9dc224f629bd1161842a4693dd1ee416` (read-only).
- `main`: `0339f608ea3055254128e7008210a1311838a14d` (read-only).
- Preserved the immediately preceding Flame hardening commits `6f20eea6950274755365a2aca76e732355688442` and `7d8431b0c10b6f5a4637686abf0e20e1ccbb4c9a`; they reject disabled accounts during quota reservation and assert that quota is not consumed.

### Validation status
- Focused PHP and Node tests, TypeScript, and production build were not run locally in this connector-only environment.
- No GitHub Actions run was returned for the new implementation HEAD `6ca008c...` at checkpoint capture. Previous-head runs on `7d8431b...` (tests pending; MySQL and security in progress) do not validate this commit.
- Added regression assertions are committed, but results remain unverified until exact-head CI completes.
- No PR or public release was created.

### Files changed in the implementation commit
- `app/Http/Controllers/Growth/LenyaClubAdminController.php`
- `tests/Feature/LenyaClub/LenyaClubGameAdminTest.php`
- `tests/Frontend/LenyaClub/game-engine-contract.test.mjs`

### Remaining work / exact next actions
1. Obtain CI runs for the exact implementation HEAD and inspect any failures; do not treat previous-head runs as validation.
2. Continue the Stage 9 review of Flame, QR and Poster success-event integration, including disabled-account and idempotent quota behavior.
3. Complete XP/badge, campaign backfill, redemption concurrency and expiry regression review.
4. Review Club admin permissions/audit and accessibility/RTL/reduced-motion contracts; complete visual browser acceptance when an executable project environment is available.
5. Refresh this checkpoint after the next verified milestone. Keep the feature branch isolated; no integration is authorized.


## 12. Update — 2026-12-31 — Flame quota hardening and verified-reward boundary

- `LenyaClubFlameLabQuota::reserve` now locks the user and rejects disabled accounts before checking/replaying or creating a reservation.
- Replaying the same request UUID is idempotent and does not consume another daily request.
- Feature tests now verify disabled-account rejection, repeated-request idempotency, user-scoped quota, and that quota reservations produce no Club XP, Platform Mission Points or mission progress.
- Flame Lab currently persists quota reservations only; it does not persist a trusted completed AI result. Therefore, reservation, prompt selection and ordinary text chat do not trigger a Club mission, meaningful-activity event or reward. This is intentional anti-abuse behavior, not a missing client callback.
- A future Flame completion reward requires a durable server-owned success record/status and a trusted completion event emitted only after the AI result has actually completed. Do not grant from the reserve endpoint or browser state.

### Latest commit chain
- `6f20eea6950274755365a2aca76e732355688442` — disabled-user guard and Flame quota replay tests.
- `7d8431b0c10b6f5a4637686abf0e20e1ccbb4c9a` — explicit disabled-user assertion and verify no reservation row.
- `6ca008cbdcb773788abe63e0c6fb1409f6512ebb` — use immutable Platform Mission Points ledger for campaign award totals; eliminate N+1 admin counts; regression tests.
- `4cf08990219379d581c279d8a77af3e32e5dc94b` — checkpoint ledger-backed admin reporting.

### Exact-head CI at application commit `6ca008cbdcb773788abe63e0c6fb1409f6512ebb`
- Dependency security audit: run `52934799140`, success.
- MySQL operations: run `52934799118`, in progress at last poll.
- Tests: run `52934799114`, pending at last poll.
- These runs validate application commit `6ca008c...`, not the later documentation-only commit `4cf0899...`.
- No local PHP/Pest, TypeScript or production build commands were run in this connector-only environment.

### Repository governance
- Feature branch HEAD before this documentation update: `4cf08990219379d581c279d8a77af3e32e5dc94b`; compared with `development`: 39 ahead, 34 behind.
- `development`: `54cf249b9dc224f629bd1161842a4693dd1ee416`; `main`: `0339f608ea3055254128e7008210a1311838a14d`. Both remain unchanged.
- No PR, merge, rebase, cherry-pick or public release was created.

### Next actions
1. Poll MySQL and test run IDs `52934799118` and `52934799114`; inspect exact failing job logs before making changes.
2. Continue XP/badge and reward redemption/expiry acceptance; verify ledger-backed totals and concurrency.
3. Complete Flame success-event architecture only when a server-owned completed-result record exists.
4. Continue responsive/RTL/reduced-motion and screen-reader checks; no local visual acceptance is claimed.
5. Preserve branch isolation; do not merge/rebase without explicit authorization.

## 13. Update — 2026-12-31 — Scheduled Start grant re-evaluation tests

### Added acceptance coverage
- Test commit: `1ea97644031f171b38395ced554571791b555442` (`test(rewards): cover scheduled grant re-evaluation`).
- Added `test_scheduled_start_grant_moves_forward_when_personal_start_period_is_extended`: after a Start reward is scheduled, extending the Personal Tenant's existing Start subscription causes the due scheduler to move the grant's effective start/end forward; the next due run activates a full 30 days from the actual activation time.
- Added `test_scheduled_start_grant_becomes_voucher_when_personal_plan_is_upgraded_before_activation`: upgrading the Personal Tenant before the scheduled date converts the scheduled grant/redemption to a voucher with null effective dates; it remains unapplied until the user later becomes eligible and explicitly activates it.
- Both tests assert the Platform Mission Points balance remains 500 after the initial 1000-point redemption; scheduler re-evaluation and voucher activation do not debit points again.
- No production code or migration was changed in this milestone.

### Git state
- Feature branch: `feature/lenya-club-complete-experience`.
- Test commit: `1ea97644031f171b38395ced554571791b555442`.
- The feature branch is 41 commits ahead and 34 behind read-only `origin/development` (`54cf249b9dc224f629bd1161842a4693dd1ee416)); no synchronization/rebase/merge was performed.
- Read-only `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Both base branches remain untouched. No PR or release was created.

### Files / migrations
- Changed: `tests/Feature/PlatformMissions/RewardRedemptionServiceTest.php`.
- New files: none.
- Migrations: none.
- Production source changed: none.

### Validation
- Local PHP/Pest, Node, TypeScript and build commands were not executable in this GitHub-connector-only session; do not mark them passed.
- Exact-head Actions for `1ea97644031f171b38395ced554571791b555442`:
  - Tests run `52935302468`: pending.
  - MySQL operations run `52935302456`: pending.
  - Dependency security audit run `52935302478`: queued.
- Prior implementation-head security audit `52934799140` succeeded for `6ca008c...`; it does not replace exact-head checks for this test commit.
- No confirmed code failure is recorded. CI validation is the outstanding risk.

### Next actions
1. Poll the three exact-head workflows above and inspect failing job logs if any run fails.
2. Continue reward lifecycle concurrency/idempotency review and XP/badge/backfill acceptance.
3. Review admin permission/audit and responsive, RTL/LTR, keyboard and reduced-motion acceptance.
4. Run final project-defined focused tests, full frontend contracts, type check and build in CI or a local checkout before delivery.
5. Keep this branch separate; do not merge, rebase or open a PR without explicit authorization.

## 14. Update — 2026-12-31 — Club administrator access and audit regression coverage

### Delivered
- Test commit: `654cf52ed3b783624d97653e244eb6d4e3c00640` (`test(club-admin): cover disabled admin access and audit`).
- Expanded `LenyaClubBadgeAdminTest`: a regular authenticated account is denied access to the Club admin dashboard with HTTP 403, not merely denied a write request.
- Added a disabled-platform-admin case proving a disabled account is rejected for both the Club admin read endpoint and badge creation, with no badge row persisted.
- Added a regression assertion that badge updates emit `club.badge.updated` with the correct subject ID in `platform_mission_audit_events`.
- Source review confirmed every Club admin and Platform Mission admin route is nested within the `auth + EnsureGrowthPlatformAdmin + growth-admin throttle` route group. The middleware rejects missing, non-allowlisted and disabled accounts. Club level, settings, badge, poster-template and scenario create/update operations call the audit helper.
- No production source or migration changed in this milestone.

### Branch and changed files
- Branch: `feature/lenya-club-complete-experience`.
- Test commit: `654cf52ed3b783624d97653e244eb6d4e3c00640`.
- Changed file in this app/test commit: `tests/Feature/LenyaClub/LenyaClubBadgeAdminTest.php`.
- Test coverage from the preceding test commit `1ea97644031f171b38395ced554571791b555442` remains present for Start-grant rescheduling and voucher conversion after a Personal Tenant upgrade.
- No new files or migrations; no production source changes in these last two test-only milestones.
- Branch comparison: 43 commits ahead, 34 behind read-only `origin/development` `54cf249b9dc224f629bd1161842a4693dd1ee416`. No synchronization or rebase.
- Read-only `main`: `0339f608ea3055254128e7008210a1311838a14d`. Both protected base branches remain untouched. No PR/release/merge.

### Validation at exact app/test HEAD
- GitHub Actions for `654cf52ed3b783624d97653e244eb6d4e3c00640`:
  - Tests run `52935502112`: pending.
  - MySQL operations run `52935502105`: pending.
  - Dependency security audit run `52935502195`: in progress.
- Local PHP/Pest, Node, TypeScript and build execution remains unavailable in this connector-only environment.
- The prior exact-head security audit on `1ea9764...` succeeded, but it is not a substitute for the current HEAD workflow.
- No test failure is confirmed; all three exact-head checks are still in progress or pending.

### Next
1. Poll exact-head workflow IDs `52935502112`, `52935502105`, and `52935502195`; inspect logs on any failure.
2. Continue mission/XP/backfill and reward concurrency review.
3. Finish accessibility, responsive/RTL/LTR, reduced-motion and keyboard acceptance; record local WAMP/browser acceptance as pending until it is actually run.
4. Run project-defined final tests/contracts/type check/build before delivery.
5. Keep the feature branch isolated; no integration is authorized.

## 15. Update — 2026-12-31 — Disabled-account guard in the central Platform Mission Points ledger

### Delivered
- Implementation commit: `82c564e8e340171d5be7e01ff76ab023ed1da9bd` (`fix(missions): reject point credits for disabled users`).
- `PointsLedgerService::credit` now locks and checks the authoritative user row before creating or replaying a credit. Disabled accounts receive an authorization denial; no new points ledger entry is written.
- Added direct service regression coverage in `PointsLedgerServiceTest`.
- Test commit: `9d525483afae9e25bd63e1d0ad7816e2b8637ca5` (`test(missions): block admin credits to disabled users`).
- Added an admin endpoint regression proving manual credit to a disabled user is forbidden and writes neither a points-ledger row nor an audit event.
- Earlier commits in this segment also cover scheduled Start reward re-evaluation, voucher conversion after Personal Tenant upgrade, admin read/write denial for regular/disabled accounts, and audit coverage for badge updates.
- Club XP, Platform Mission Points and Workspace Loyalty remain separate; only the Platform Mission Points credit service was hardened here. No new migration.

### Branch and files
- Feature branch: `feature/lenya-club-complete-experience`.
- Latest test commit: `9d525483afae9e25bd63e1d0ad7816e2b8637ca5`.
- Comparison at this point: `46` ahead, `34` behind read-only `origin/development` `54cf249b9dc224f629bd1161842a4693dd1ee416`.
- Read-only `main`: `0339f608ea3055254128e7008210a1311838a14d`. Neither protected branch was modified.
- Files changed across these new milestones:
  - `app/Services/PlatformMissions/PointsLedgerService.php`
  - `tests/Feature/PlatformMissions/PointsLedgerServiceTest.php`
  - `tests/Feature/PlatformMissions/PlatformMissionsAdminAdjustPointsTest.php`
  - `tests/Feature/PlatformMissions/RewardRedemptionServiceTest.php`
  - `tests/Feature/LenyaClub/LenyaClubBadgeAdminTest.php`
- No new files or migrations. No PR, merge, rebase, cherry-pick or public release.

### Validation
- Local PHPUnit/Pest, TypeScript, frontend contracts and production build were not run in this connector-only session.
- GitHub Actions query for exact test commit `9d525483afae9e25bd63e1d0ad7816e2b8637ca5` returned no workflow runs at checkpoint capture. This is unverified, not a pass.
- Prior exact-head workflows on commit `654cf52...`: test run `52935502112` pending, MySQL `52935502105` pending and dependency audit `52935502195` in progress at the last recorded poll. Those do not validate the later disabled-account service guard.
- No test result for the two new disabled-account cases is claimed.

### Next actions
1. Check whether CI starts for `9d525483...`; obtain exact-head tests, MySQL and security runs or document the workflow trigger blocker.
2. Continue mission/XP race-condition and reward concurrency/idempotency review.
3. Finish responsive, RTL/LTR, accessibility, keyboard and reduced-motion acceptance, then record owner-side WAMP/browser results separately.
4. Run all project-defined focused tests, frontend contracts, type check and production build before handoff.
5. Keep this branch isolated; no integration is authorized.

## 16. Update — 2026-12-31 — Disabled-account protection for point debits

### Delivered
- Implementation commit: `78de7a913ed6af77a200d0daca4956a4068378d0` (`fix(missions): block point debits for disabled users`).
- `PointsLedgerService::debit` now locks and checks the authoritative user row, rejecting disabled accounts before checking idempotent replay or writing any allocation/debit entries.
- `PlatformMissionsAdminController::adjustPoints` now independently rejects disabled target accounts before any existing-operation replay. Thus both manual credit and manual debit to disabled accounts are blocked and no audit event is written for rejected adjustments.
- Added regression tests for direct service debit rejection and the negative admin adjustment endpoint, asserting no ledger transaction or audit event is created.
- This complements the previous commit's central disabled-account credit check; both incoming and outgoing Platform Mission Points operations are now guarded. Club XP remains a distinct ledger and Workspace Loyalty remains separate.
- No migration or new file was introduced.

### Exact file changes
- `app/Services/PlatformMissions/PointsLedgerService.php`
- `app/Http/Controllers/Growth/PlatformMissionsAdminController.php`
- `tests/Feature/PlatformMissions/PointsLedgerServiceTest.php`
- `tests/Feature/PlatformMissions/PlatformMissionsAdminAdjustPointsTest.php`

### Git state
- Feature branch: `feature/lenya-club-complete-experience`.
- Latest code/test commit: `78de7a913ed6af77a200d0daca4956a4068378d0`.
- Checkpoint parent before this update: `78de7a913ed6af77a200d0daca4956a4068378d0`.
- Feature vs read-only `origin/development`: `48` ahead / `34` behind.
- Read-only `development`: `54cf249b9dc224f629bd1161842a4693dd1ee416`.
- Read-only `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- No merge/rebase/cherry-pick, PR or release. Both protected branches remain unchanged.

### Validation
- Exact-head Actions for `78de7a913ed6af77a200d0daca4956a4068378d0`:
  - Security audit `52936275835`: queued.
  - Tests `52936275909`: pending.
  - MySQL operations `52936275813`: pending.
- No local PHP/Node/TypeScript/build commands were run in this connector-only session. No results are marked passed.
- The previous exact-head security run on `9d525483...` succeeded, but it does not validate this commit.
- Manual Windows/WAMP browser acceptance remains outstanding; see `docs/checkpoints/LENYA_CLUB_LOCAL_ACCEPTANCE.md`.

### Next actions
1. Poll and inspect exact-head security, tests and MySQL runs for `78de7a9...`; fix only confirmed failures.
2. Finish review of mission/XP concurrency, campaign backfill and grant expiry edge cases.
3. Review RTL/LTR, keyboard/focus, screen-reader, reduced-motion and mobile acceptance; browser/WAMP acceptance must be run by an environment that can execute the app.
4. Run exact project commands for focused PHP tests, frontend contracts, type check and build in CI or local checkout before delivery.
5. Keep all remaining work on this feature branch; do not merge or open a PR without separate explicit permission.

## 17. Update — 2026-12-31 — Fair legacy Personal Tenant milestone backfill

### Delivered
- Implementation/test commit: `1121a63f101d9cbfb054a74dfbc2a7b04208916e` (`fix(missions): backfill verified legacy personal workspaces`).
- Expanded `BackfillStart30DayClubCampaign` to inspect active (non-disabled) existing accounts in bounded ID batches, rather than filtering the entire batch to email-verified accounts only.
- The command evaluates email verification only when `email_verified_at` is persisted; profile completion only when both verified email and a nonblank stored name exist.
- It also evaluates `user.personal_workspace_provisioned`; `MissionEvaluator` verifies Personal Tenant owner ID, linked personal workspace, and active owner memberships before a mission can complete.
- No fake registration, QR, poster, module activity, or three-day activity evidence is synthesized. The 12 Start campaign missions and 1300 maximum points remain unchanged; this supports any active, explicitly configured personal-workspace event mission without adding campaign points.
- Extended the backfill test to prove an old unverified account with an already-provisioned, user-owned Personal Tenant can receive only that verifiable workspace mission, while an unverified account without it receives no points. A second run does not duplicate ledger or progress rows.
- No migration, schema change, new file, or reward change.

### Files changed
- `app/Console/Commands/BackfillStart30DayClubCampaign.php`
- `tests/Feature/PlatformMissions/Start30DayCampaignBackfillTest.php`

### Git state
- Feature branch: `feature/lenya-club-complete-experience`.
- Latest application/test commit: `1121a63f101d9cbfb054a74dfbc2a7b04208916e`.
- Comparison against read-only `origin/development`: `50` ahead / `34` behind.
- Read-only `development`: `54cf249b9dc224f629bd1161842a4693dd1ee416`; read-only `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- No protected base branch was written. No PR, merge, rebase, cherry-pick or release.

### Validation
- Exact-head Actions for `1121a63...`:
  - Tests run `52936681735`: pending.
  - MySQL operations run `52936681848`: pending.
  - Dependency security audit run `52936681555`: queued.
- No local PHP/Node/TypeScript/build was executed in the connector-only session. No test is marked passed based solely on static review.
- Previous commit `78de7a9...` has a successful dependency audit, but it does not validate this updated Backfill code.

### Next actions
1. Poll all three exact-head workflows and inspect test/MySQL failures if any.
2. Finish edge-case review of mission/backfill concurrency and reward expiry/activation boundaries.
3. Complete UI keyboard, screen-reader, RTL/LTR, mobile and reduced-motion review; browser/WAMP acceptance remains an environment-side task until run.
4. Run the complete project-defined acceptance suite/build before delivery.
5. Keep all changes on this branch, with no merge or PR without explicit authorization.


## 16. Update — 2026-12-31 — Clarify campaign duration versus points expiry

- Verified `MissionEvaluator::completeEventMission`: a mission's `points_expire_days = null` falls back to `config('platform_missions.points_expire_days')`; the platform default is 365 days, configurable via `PLATFORM_POINTS_EXPIRE_DAYS`.
- Kept the existing global expiry policy; no campaign-only permanent points or ledger rewrite was introduced.
- Corrected the Start campaign UI copy: the route itself has no completion deadline and does not require daily login, but each earned points lot retains the global expiry policy and its exact date is shown in the wallet.
- Updated the product contract and added a frontend assertion covering the wording and configured default.
- This distinction preserves non-consecutive meaningful-activity days and pause-friendly mission progress without promising permanent points.
- No migration or production service change in this milestone.



## 17. Update — 2026-12-31 — Correct campaign points-expiry messaging and verify ledger policy

- Confirmed `MissionEvaluator::completeEventMission` applies `$mission->points_expire_days ?? config('platform_missions.points_expire_days', 365)`. A null mission field does not mean permanent credit; it uses the platform-wide policy (365 days by default, configurable through `PLATFORM_POINTS_EXPIRE_DAYS`).
- Kept the global expiry policy unchanged. No permanent campaign-specific points and no ledger rewrite were introduced.
- Updated the campaign UI to clarify that the route itself has no deadline or daily-login requirement, while each earned points lot still has the global expiry date displayed in the wallet.
- Added a frontend contract and backend feature test proving the seeded `start-30d-email` mission (null expiry override) writes the expected 365-day expiry to `user_points_ledger`.
- Commit `2127d832f66b8f4d7293d5e5b172ae45906847ed` — campaign expiry copy and frontend contract.
- Commit `b1fec3a432bf94372e228fdd02da649a3102b183` — backend ledger expiry regression test.

### Current validation at implementation/test HEAD `b1fec3a432bf94372e228fdd02da649a3102b183`
- Dependency security audit: run `52937292152`, success.
- MySQL operations: run `52937292208`, in progress. Container/PHP setup and dependency installation succeeded; MySQL migrations were running at last poll; full Laravel suite and rollback/reapply remain pending.
- Tests workflow: run `52937292164`, pending (quality job not yet started).
- No local PHP/Pest, Node, TypeScript or production build command was run in this connector-only environment.
- Comparison to `development`: 53 commits ahead, 34 behind. `development` remains `54cf249b9dc224f629bd1161842a4693dd1ee416`; `main` remains `0339f608ea3055254128e7008210a1311838a14d`. No merge, rebase, PR or release.
- Detailed current product contract: `docs/product/lenya-club-complete-experience.md`.

### Next actions
1. Poll exact-head test/MySQL workflows and inspect any failing job logs.
2. Continue accessibility and browser/WAMP acceptance; do not mark those as passed without execution.
3. Keep the feature branch isolated; no integration is authorized.

## 18. Update — 2026-12-31 — Source-verified legacy activity backfill, guide recording and Flame isolation

### Delivered on the dedicated feature branch
- Latest application HEAD at checkpoint: `80f4598c2553909a59615f020c5cfad85f2fea4b`.
- `BackfillStart30DayClubCampaign` now recovers existing persisted evidence for QR saves, poster saves, structured feedback, owned business workspaces, successful completed financial/inventory game attempts, the versioned learning guide, and audit-backed module activity.
- Historical `platform_mission_activity_days` rows use the original source timestamp and the user's activity timezone; module activity reuses the persisted activity date. Invalid timestamps are skipped rather than replaced with the current day.
- The three-day milestone is evaluated after historical days have been restored. Mission-level awards are evaluated once per user/source type, and the unique activity source key plus the mission evaluator keep reruns idempotent.
- Guide completion now passes through `PlatformMissionActivityRecorder`, which revalidates ownership, version and all three correct answers; new and backfilled guide activity uses the guide's actual `completed_at`.
- Added a full legacy evidence fixture spanning the 12 Start campaign tasks, with checks for the 1300-point maximum, source ownership, original activity dates, three-day history and no duplicate rows on rerun.
- Added explicit guide recorder coverage proving that replaying an old guide completion records its original day rather than the day the Backfill runs.
- Fixed the test parse error found by the MySQL workflow at commit `1d5bed7...` in commit `70ca2dc44f456cc66fe945832dbae2075b39dae4`; the failed run was caused by a missing method-closing brace, not by migrations.
- Hardened live activity recording to use persisted source timestamps in commit `87cba2cbf5a675029d9a73a410d62b2a6d4d8dfa`.
- Preserved the concurrent Flame Lab improvement: a stable, per-user, private, tenantless/workspaceless conversation is now created and bound to the Flame assistant UI. The global web middleware already enforces active-account access; quota reservations remain separately server-enforced and idempotent.
- Clarified that the route has no completion deadline or daily-login streak, while points still follow the global expiry policy (365 days by default). Added UI/backend contract coverage for the exact expiry date.

### Relevant commit chain
- `1cc876e8dde01d9b54d1dab76d1310591ccc35c6` — add verified historical evidence backfill.
- `11fad001fd35fa97fefa0c21df58a5e3ce97583c` — guide recorder integration and full historical evidence fixture.
- `6741a8842f23b6e8e28792390e52b69e3f40a144` — align the module mission fixture key and product contract wording.
- `1d5bed7f6838a9d98fec7d98fc948f32f5037410` — evaluate one-time missions once per user after restoring sources.
- `70ca2dc44f456cc66fe945832dbae2075b39dae4` — fix the missing test method brace found by CI.
- `87cba2cbf5a675029d9a73a410d62b2a6d4d8dfa` — preserve historical source timestamps in live activity recording and add a date regression test.
- `80f4598c2553909a59615f020c5cfad85f2fea4b` — bind Flame Lab to the dedicated private conversation.
- Earlier adjacent safeguards remain: disabled accounts cannot receive or spend Platform Mission Points; admin positive/negative adjustments are blocked before idempotent replay and leave no ledger/audit side effects.

### Validation at exact HEAD `80f4598c2553909a59615f020c5cfad85f2fea4b`
- Dependency security audit: run `52940183596`, **success**.
- MySQL 8.4 workflow: run `52940183581`, in progress at checkpoint capture; PHP setup/dependency install completed and migration execution was in progress. Full Laravel tests and rollback/reapply were not yet reported.
- Tests/quality workflow: run `52940183693`, pending at checkpoint capture.
- Earlier MySQL run for `1d5bed7...` failed at PHPUnit load because of the test syntax error; that exact issue was corrected in `70ca2dc...`. The older failed run is not evidence about current HEAD.
- No local PHP/Pest, Node, TypeScript or production build was run in this connector session.
- Static UI review found RTL layout, semantic fieldsets/labels, focus styles, progress ARIA and reduced-motion rules on the Club guide/game/dashboard flows. Full browser/screen-reader/mobile acceptance remains outstanding.

### Git governance and current comparison
- Working branch: `feature/lenya-club-complete-experience`.
- Feature HEAD: `80f4598c2553909a59615f020c5cfad85f2fea4b`; feature is `61` commits ahead / `34` behind read-only `development`.
- Read-only `development`: `54cf249b9dc224f629bd1161842a4693dd1ee416`.
- Read-only `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Neither protected base branch was modified. No rebase, merge, cherry-pick, PR or release occurred.

### Next actions
1. Poll exact-HEAD test and MySQL workflows; inspect the exact failed test/log rather than relying on earlier-head output.
2. Fix only confirmed failures and rerun CI at the resulting HEAD.
3. Complete source-verified backfill boundary tests (other-user sources, disabled users, invalid/missing timestamps, resumed batches) and review reward activation/expiry concurrency.
4. Finish accessible browser acceptance at 375/768/1440px, RTL/LTR, keyboard, screen reader and reduced-motion; record actual owner-side WAMP acceptance separately.
5. Run the final full PHPUnit/MySQL/SQLite suites, frontend contracts, type check and production build before any delivery decision.
6. Keep the branch isolated; no merge or PR without explicit permission.

## 19. Update — 2026-12-31 — Resumable and ownership-safe legacy backfill regression

### Delivered
- Test commit: `57ec7a650a515bc5951cd938a961498d31d90101` (`test(missions): cover resumable safe legacy backfill`).
- Added a regression that processes legacy accounts in bounded `--limit` batches and resumes from an explicit `--after` user ID.
- The first batch contains a different user than the QR owner and earns no points; the resumed batch awards only the actual QR owner.
- A disabled account with its own persisted QR is not processed or credited, and an additional resumed run does not create more ledger or activity-day rows.
- The larger Backfill evidence fixture remains in place for all 12 Start campaign milestones, original timestamps, 1300 maximum points, and repeat-run idempotency.
- No production source, migration or campaign reward changed in this test-only commit.

### Exact validation
- Latest app/test commit: `57ec7a650a515bc5951cd938a961498d31d90101`.
- MySQL 8.4 workflow run `52940616695`: `queued` / `no conclusion yet` at checkpoint capture. No test result is claimed until the run finishes.
- The previous HEAD `80f4598...` security audit `52940183596` succeeded; it predates this test-only commit and is not a security result for the exact current HEAD.
- Exact-head tests workflow had not yet appeared in the Actions query at checkpoint capture.
- Local PHP/Node/TypeScript/build commands were not run in this connector session.

### Git state
- Branch: `feature/lenya-club-complete-experience`.
- Current application/test HEAD: `57ec7a650a515bc5951cd938a961498d31d90101`.
- Feature comparison: `63` ahead / `34` behind read-only `development`.
- Read-only `development`: `54cf249b9dc224f629bd1161842a4693dd1ee416`; read-only `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- No base branch was changed; no merge, rebase, cherry-pick, PR or release.

### Next actions
1. Wait for exact-head MySQL and quality workflows, inspect test output and correct only confirmed failures.
2. Add any remaining invalid-source/date and partial-batch regression cases only where the source contract requires them.
3. Complete the reward expiry/activation concurrency and Club admin/accessibility acceptance review.
4. Keep browser/WAMP acceptance as pending until it is run in an executable local environment; retain the feature branch in isolation.

## 20. Update — 2026-12-31 — Reward expiry and scheduled activation idempotency coverage

### Delivered
- Test commit `9912b954d2c33c999c156f34ff4af79d007242a6` extends the reward expiry test: the expiry job writes one `reward_grant.expired` audit event, the Personal Tenant base subscription remains on its original Personal plan, and the previously debited points balance is unchanged. A second job run leaves both grant/redemption expired and does not create another audit row.
- Test commit `bf5230fc2ba62c2e0c068ace4d6e765ed4883059` extends the scheduled activation test: a second direct activation attempt after the grant is active returns false, leaves the grant active, records no second `reward_grant.activated` audit event and does not debit points again.
- Existing lifecycle coverage also verifies scheduled extension when the base Start period is extended, voucher conversion after a Personal plan upgrade, explicit later voucher activation, and no modification of unrelated commercial Tenants.
- Production source and migrations were not changed in these two test-only commits.

### Exact-head validation status
- Latest application/test commit: `bf5230fc2ba62c2e0c068ace4d6e765ed4883059`.
- Tests workflow: run `52941215985`, `pending` / `no conclusion yet`.
- Dependency security audit: run `52941216007`, `queued` / `no conclusion yet`.
- No MySQL workflow had been returned for `bf5230f...` at checkpoint capture. The previous MySQL run for `9912b95...` (`52941103838`) was cancelled when the next commit was pushed; it is not a pass.
- Full Laravel suite, rollback/reapply, frontend contracts, TypeScript and production build remain unverified at this HEAD.

### Git state
- Branch: `feature/lenya-club-complete-experience`.
- App/test HEAD: `bf5230fc2ba62c2e0c068ace4d6e765ed4883059`.
- Comparison against read-only `development`: `67` ahead / `179` behind.
- Read-only `development`: `85232b00b27f2f0c0ce1d33640f80582ddea91a7`.
- Read-only `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- The development branch has advanced significantly since the last checkpoint; no synchronization was performed. Both base branches remain untouched. No merge, rebase, cherry-pick, PR or release.

### Next actions
1. Resolve exact-head tests/security and obtain a MySQL 8.4 run for the updated test commit.
2. Inspect all exact failing job logs and fix confirmed issues only.
3. Complete manual browser/accessibility checks and reward/mission concurrency review.
4. Keep the branch isolated; no integration is authorized.

## 21. Update — 2026-12-31 — Disabled-account scheduler queue starvation fix

### Delivered
- Application/test HEAD: `a575129e5c21cd7579d77682eaabb936184caaa3`.
- `ActivateScheduledPlatformRewardGrants` now filters out grants whose owner account is disabled in the candidate query, before applying the bounded `--limit`.
- The service-level check remains as defense in depth. Due grants belonging to disabled users remain scheduled and are eligible again after the account is re-enabled.
- Added a two-user regression with `--limit=1`: the older disabled user's overdue grant must not occupy the queue slot or starve a later active user's grant; after re-enabling the first user, that grant activates in the next batch.
- Latest test commit also covers due-grant resumption for a disabled user, expiry auditing/idempotency, scheduled activation idempotency, points remaining unchanged, and Personal Tenant base-plan preservation.
- Preserved concurrent commit `81bf61b0da9abcdc91e0287196dc14d928c53194`: aligned multi-step game tests, updated active campaign quota assertions and campaign seed state in tests, corrected disabled-admin HTTP expectations, normalized a financial decimal assertion, and repaired the Carbon/AuthorizationException imports. No change from that commit was reverted.

### Exact-head validation for `a575129e5c21cd7579d77682eaabb936184caaa3`
- Dependency vulnerability audit: run `52942191786`, **success**.
- MySQL 8.4: run `52942190635`; migrations and PHP dependency installation succeeded; the full Laravel suite is currently running. Rollback/reapply remains pending.
- Tests/quality: run `52942192139`, pending; no job has started at the last poll.
- Previous HEAD `0f1323225ff29b9fd110299df5c36af9fa6ba83a`: security audit `52941638883` succeeded; MySQL run `52941638874` completed migrations and latest migration rollback/reapply successfully but was cancelled during the full Laravel suite when the branch advanced; SQLite full PHPUnit suite `52941638896` is still running. These are not exact-head results for `a575129...`.
- No local PHP, Node, TypeScript or frontend build ran in this connector session.

### Files changed in latest code commit `a575129...`
- `app/Console/Commands/ActivateScheduledPlatformRewardGrants.php`
- `tests/Feature/PlatformMissions/RewardRedemptionServiceTest.php`

### Git and governance
- Working branch: `feature/lenya-club-complete-experience`.
- Latest code/test SHA: `a575129e5c21cd7579d77682eaabb936184caaa3`.
- Feature comparison: `71` ahead / `179` behind the read-only `development` branch.
- Read-only `development`: `85232b00b27f2f0c0ce1d33640f80582ddea91a7`.
- Read-only `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- The branches are diverged; no synchronization/rebase/merge was performed. Neither protected base branch was written. No PR or release.

### Next actions
1. Obtain exact-head SQLite quality and MySQL full-suite/rollback results for `a575129...`; inspect logs for any failures.
2. Correct only confirmed failures and rerun workflows on the resulting code HEAD.
3. Complete remaining reward/backfill boundary coverage, admin audit acceptance and RTL/mobile/keyboard/screen-reader/reduced-motion browser checks.
4. Record WAMP acceptance only after the user-side executable environment actually runs it.
5. Keep this branch isolated until separately authorized.


## 22. Status — 2026-12-31 — Exact-head CI and progress review

### Branch state
- Dedicated branch: `feature/lenya-club-complete-experience`.
- Latest application/test HEAD: `4a43c1c6021109689e615280c365eb5e13d8937b`.
- Recent changes after the previous checkpoint: `4c0b154c6ecfc02da108fa21dae3760c1e223022` fixed reward/historical activity regressions; `de84d9d8d54246b92f1a7dc17440c24a13a3bbce` added row locking when ignoring a bank transaction; `4a43c1c6021109689e615280c365eb5e13d8937b` added the matching row lock when restoring a bank transaction and aligned the reward quota snapshot fixture.
- Against current read-only `development` `e789f3ea75e04abec4bdda129b9acbee589ca25a`: **75 ahead / 214 behind; diverged**. Merge base remains `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`. Do not synchronize this branch by merge/rebase without a separately reviewed plan and explicit authorization.
- Read-only `main`: `0339f608ea3055254128e7008210a1311838a14d`. No base branch was modified; no PR or release.

### Progress assessment
- Current mission estimate: **81%** across the 14 implementation/acceptance workstreams in this checkpoint. The campaign, reward lifecycle, versioned multi-step game engine, four educational scenarios, mission integration and admin reporting are substantially implemented. This is an engineering progress estimate, not release readiness.
- Still incomplete: final reward/ledger regression validation, remaining Flame completion event (must wait for a durable server-owned successful-result record; quota reservation alone must never award a mission), complete admin/accessibility review, mobile/RTL/LTR/keyboard/screen-reader/reduced-motion browser acceptance, frontend contracts/type check/build, and owner-side WAMP acceptance.

### Exact-head CI for application/test HEAD `4a43c1c...`
- Security audit run `52944562257`: **success**.
- SQLite/quality run `52944562417`: **failure**. PHPUnit: 2,453 tests, 28,791 assertions, 1 failure, 37 skipped. The single failure is `RewardRedemptionServiceTest::test_redemption_debits_points_once_and_creates_a_real_temporary_entitlement_grant`, line 71: expected quota 10, actual 3.
- MySQL 8.4 run `52944562293`: **failure**. 2,449 passed, 1 failed, 3 skipped (28,355 assertions). Same single quota assertion at `RewardRedemptionServiceTest.php:71`. MySQL migrations passed and latest-three-migrations rollback/reapply passed.
- The quota grant snapshot and its earlier assertions now both say `workspace_members = 3`; the effective entitlement resolver reads that immutable active-grant snapshot. The remaining line-71 expectation of 10 appears stale and should be reconciled to the intended Start quota, then both full suites rerun. Do not mark the failure cleared until exact-head reruns pass.
- Because the PHP quality step failed, dependent SQLite receipt/workflow/rollback checks, frontend dependency install/contracts, TypeScript generation, static quality, OpenAPI lint and production build were skipped. No passing result is claimed for them.
- Local PHP/Node/TypeScript/build or Windows/WAMP acceptance was not run in this connector session.

### Next actions
1. Correct and narrowly test the stale quota expectation against the immutable grant snapshot; retain a regression proving later catalogue edits do not mutate issued quotas.
2. Rerun exact-head SQLite/quality and MySQL 8.4; confirm full suites and migration rollback/reapply pass.
3. Run frontend contracts, TypeScript, static checks, OpenAPI lint and production build; inspect any exact failures before claiming readiness.
4. Finish Club admin permission/audit and responsive, RTL/LTR, keyboard, screen-reader and reduced-motion checks; keep WAMP acceptance pending until actually executed.
5. Keep this dedicated feature branch isolated. No merge, rebase, cherry-pick, PR or release is authorized by this status update.


## 23. Update — 2026-12-31 — Reward quota expectation correction and merge-readiness review

### Delivered
- Application/test commit: `82945b4e743d39d47e53200028b0acddc40468a1`.
- Fixed the exact CI regression in `tests/Feature/PlatformMissions/RewardRedemptionServiceTest.php`: the workspace-member quota assertion now expects `3`, matching both the issued immutable grant snapshot and the adjacent branch-quota assertion. The entitlement resolver correctly reads the issued snapshot; production quota logic and plan catalogue values were not changed.
- Exact-head dependency security audit run `52989540428`: **success**.
- Exact-head SQLite/quality run `52989540589`: still **in progress** at checkpoint capture; full SQLite PHPUnit suite was running. Frontend contracts, type generation, static checks and production build had not started.
- Exact-head MySQL 8.4 run `52989540423`: still **in progress** at checkpoint capture; MySQL migrations completed successfully and the full Laravel suite was running. Migration rollback/reapply had not started for this head.
- Previous code-head evidence is not carried forward as a pass: the preceding `4a43c1c...` SQLite and MySQL runs both failed only at the stale quota assertion. The successful security audit and MySQL migration rollback/reapply at that older head do not replace exact-head validation.

### Merge-readiness review (read-only)
- Feature HEAD: `82945b4e743d39d47e53200028b0acddc40468a1`.
- `development`: `2cb51fa33a9f9b8ce92dd30d1e6b4c7e2cbffe6b`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Compare against `development`: **77 commits ahead / 216 behind; diverged**. Merge base: `0304f2c805c1b399cf6a7bb1fc02e967c5869e9a`.
- Comparing each branch from the merge base shows 60 feature-changed paths and 79 development-changed paths, with four overlapping paths:
  1. `app/Services/Financial/FinancialDocumentService.php`: both branches add the same bank-account `lockForUpdate()` safeguard.
  2. `tests/Feature/Financial/ChequeManagementTest.php`: both branches make the same SQLite-tolerant decimal assertions.
  3. `package.json`: both branches edit `test:frontend:contracts`. The feature branch includes the Lenya Club game contract; development includes its two newer dashboard/background contracts. This script needs a deliberate union when integrating, alongside the corresponding test files.
  4. `docs/DEVELOPMENT_CHECKPOINT.md`: both branches append to the large historical checkpoint; a manual append-preserving reconciliation will be needed.
- No PR was opened. No merge, rebase, cherry-pick, push to `development`, or write to `main` was performed.

### Remaining release blockers
1. Obtain completed exact-head SQLite and MySQL results; fix only confirmed failures and rerun on the resulting code head.
2. Complete frontend contracts, TypeScript/static checks, OpenAPI lint and production build.
3. Complete authenticated browser review for the Club flows, including responsive widths, RTL/LTR, keyboard and screen-reader behavior, focus visibility and reduced motion. These checks were not executable in this connector-only session.
4. Complete owner-side Windows/WAMP acceptance using the safe procedure in `docs/checkpoints/LENYA_CLUB_LOCAL_ACCEPTANCE.md`; do not reset or refresh the existing database.
5. Prepare a reviewed integration plan for the 216-commit divergence and the four overlapping paths. Do not merge/rebase or open a PR without explicit authorization.

### Status
- Engineering implementation estimate remains **81%** pending the above evidence; this is not a release-readiness percentage.
- The branch is **not yet declared merge-ready**. Keep it isolated until exact-head CI and outstanding acceptance evidence are complete.
- `development` and `main` remain read-only; no integration occurred.

## 24. Merge outcome and post-merge validation — 2026-12-31

### Integration
- PR #211 (feature/lenya-club-complete-experience to development) was merged with the standard GitHub merge method after explicit user authorization.
- Source candidate: 216d410ed3bbdb9ab3a92700511c931e448abd4c.
- Merge commit: 021df961579f29c3eaf1c9b566e9632f2dd379ff.
- No merge/rebase/push was made to main; its observed SHA remained 0339f608ea3055254128e7008210a1311838a14d.
- Patched Composer lock: spomky-labs/cbor-php 3.5.2.

### Exact candidate CI evidence
- Security audit: success (53003563842 push; 53003571339 PR).
- Scanner browser: success (53003571224).
- SQLite/PHP quality: failed only at the frontend contract stage after the full PHPUnit suite, receipt tests, workflow regressions, migration rollback/reapply, static quality and OpenAPI lint had completed successfully. There were 58 frontend contract failures; 54 names also failed on the immediately preceding development CI baseline. Four additional branch-only failures remain: Live Voice callback assertion, Club game attempt success callback assertion, scheduled-redemption admin localization assertion, and missing Start campaign policy copy assertion.
- MySQL 8.4: failed one dashboard-background-speed assertion (0.16 actual vs 0.73 expected). The same assertion was present on pre-merge development CI run 52993065032; classify as an existing development issue until proven otherwise.
- Additional non-Club PR workflow failures included payment formatting, Assistant 3 formatting, Docs browser timeouts, and authenticated screenshot setup. No pass is claimed for these.

### Remaining work (post-merge)
1. Resolve the four branch-only frontend contract failures and rerun frontend contracts/build on current development.
2. Triage the shared development frontend failures and the pre-existing MySQL background speed assertion; rerun the complete test and MySQL workflows.
3. Review the other failing PR workflows with their owners (payment formatting, Assistant 3 formatting, Docs browser, authenticated screenshot setup).
4. Complete owner-side WAMP acceptance and authenticated responsive/RTL/LTR/keyboard/screen-reader/reduced-motion checks. These have not been completed in this remote GitHub session.

### Status
- Club code is integrated in development, but release readiness is not established while the above CI and local acceptance work remains.
- Do not reset or destructively migrate the user's local database. main remains untouched.