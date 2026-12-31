# Lenya Club — architecture and campaign contract

## Domain boundaries

- **Club XP** is owned by the global User and recorded only in \`lenya_club_xp_ledger\`. It controls levels, achievements and profile progression.
- **Platform Mission Points** are owned by the global User and recorded in \`user_points_ledger\`. They are consumed by reward redemption.
- **Workspace Loyalty** remains scoped to a Workspace/Tenant/customer and is not used by Club or Platform Missions.

## Existing components reused

- Club profile/XP/levels/badges: \`LenyaClubExperienceService\`, \`LenyaClubAchievementService\`, \`LenyaClubXpLedger\`, \`LenyaClubLevel\`, \`LenyaClubBadge\`, \`LenyaClubUserBadge\`.
- Games: \`LenyaClubGameService\`, \`LenyaClubGameScenario\`, \`LenyaClubGameAttempt\`.
- QR and Poster: existing personal, user-owned persistence and controllers.
- Missions and rewards: \`MissionEvaluator\`, \`PointsLedgerService\`, \`RewardRedemptionService\`, \`PlatformMission\`, \`PlatformReward\`, \`RewardRedemption\`, \`SubscriptionRewardGrant\`.
- Admin access remains behind \`EnsureGrowthPlatformAdmin\`.

## Verified campaign events

The following events are server-owned and must be satisfied by persisted user-owned records or trusted lifecycle facts:

- \`auth.email_verified\`, \`user.profile_completed\`: persisted account verification/profile state; existing accounts can be backfilled.
- \`club.learning_guide.completed\`: server-checked guide answers and a unique user/version completion row.
- \`club.game.financial_succeeded\`, \`club.game.inventory_succeeded\`, \`club.game.succeeded\`: successful attempts persisted by the game engine; the extra-scenario mission requires at least three distinct successful attempts.
- \`club.business_profile.saved\`: an owned business Workspace with a persisted selected \`workspace_profile\`.
- \`club.qr.saved\`, \`club.poster.saved\`: successfully persisted personal tool outputs.
- \`club.first_module_activity\`: an audit-backed, allowed module event already present in \`user_activity_events\`.
- \`club.meaningful_activity\`: at least three distinct local calendar dates with verified source activities.

Client payloads cannot choose event keys, mission points, XP amounts, user IDs or owners. Event missions are once-per-user and the evaluator is idempotent.

## Start 30-day route v1

- Campaign key/reward code: \`start-30d-route-v1\`.
- Goal: 1000 Platform Mission Points.
- Maximum earnable total: 1300 points across 12 milestones.
- Prize: one 30-day Start grant, redeemable once per user, on the user's Personal Tenant only.
- Mission tasks: verified email (100), profile (100), interactive guide (100), financial game (150), inventory game (150), selected business profile (100), QR saved (100), poster saved (100), first real module action (100), three meaningful activity dates (150), structured feedback (50), extra successful game scenario (100).
- Workspace/profile/module-dependent tasks are optional when access is unavailable. The 3-day task is not a daily login streak; a break does not erase prior progress.
- No registration-only award is seeded. Existing-user backfill is repeatable and credits only source-verified facts: email/profile state, owned Personal Tenant and business Workspace records, saved QR/posters, successful finance/inventory game attempts, server-checked guide completion, structured feedback, and audit-backed allowed module activity.
- Historical activity days are restored from each source record's original timestamp and the user's activity timezone. Re-running the command does not duplicate mission progress, points, or source-day rows; no synthetic tool or activity events are generated.
- No purchase, payment capture or auto-renewal is involved in this prize.

## Reward lifecycle

- Personal Tenant on Personal tier: grant can activate immediately.
- Personal Tenant already on Start with a period end: grant is scheduled after the current period for a full 30-day duration.
- Higher Personal tier: points can be redeemed into a retained voucher; activation is a later explicit user action after eligibility changes.
- Other commercial Tenants are never read or changed by this reward.
- Entitlement and quota snapshots are immutable; base subscriptions are never overwritten or downgraded.
- Scheduled grants are re-evaluated at their due time; active grant expiry removes only the temporary grant.

## Current implementation notes

- The existing grant and mission systems are reused; no replacement points ledger or Loyalty table is introduced.
- Club games now support versioned scenario/ruleset snapshots and resumable 2–12-step attempts. Wrong answers retain history without advancing; identical duplicate submissions are idempotent; stale answers for a different step are rejected; XP and mission completion happen only after the final correct step.
- Four multi-step financial/inventory learning scenarios are seeded: cash-reserve planning, card-reader settlement reconciliation, reorder calculation with confirmed inbound stock, and perishable-stock/FEFO handling. These are isolated educational simulations and never create real transactions.
- Scenario administration validates each step and creates new scenario/ruleset versions while active attempts continue using their immutable snapshots. Exact-head backend/MySQL CI remains pending.
- Historical QR/poster/game, guide, business-profile, feedback and audit-backed module activity is credited only from persisted user-owned records. The repeatable legacy backfill restores each verified source's original activity date in the user's timezone; no synthetic events are created.
- Run focused PlatformMissions/LenyaClub tests, \`npm run types:check\`, \`npm run test:frontend:contracts\`, and \`npm run build\` on a local clone/CI before merge consideration.


## Flame Lab quota and reward contract

- Flame Lab's current reserve endpoint stores only a per-user daily quota reservation. The same request UUID is idempotent; disabled users are rejected.
- A reservation, selected prompt or ordinary text chat is not a verified successful AI result. None of these events awards Club XP, Platform Mission Points or meaningful-activity mission progress.
- A future Flame reward must be tied to a durable server-owned completed-result record and a trusted completion event. The browser cannot submit a reward or mark an AI request as completed.


## Campaign timing and points validity

- The Start 30-day reward route has no completion deadline and does not require daily login or consecutive activity days.
- Platform Mission Points awarded by campaign missions still follow the platform-wide points-expiry policy (`PLATFORM_POINTS_EXPIRE_DAYS`, 365 days by default). The individual expiry date is shown in the user's points wallet.
- Campaign completion progress is not reset when the user takes a break; however, an earned points lot can expire under the global policy before redemption. The interface must not imply that points themselves are permanent.
