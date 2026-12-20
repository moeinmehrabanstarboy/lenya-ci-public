# Checkpoint — Lenya Club personal experience

- Date: 2026-12-20
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `development`
- Last fully validated application/test head for this work: `ec988735c8f012b1c37bc9fcf5fcbe6e9aac48f4`.
- Current `development` tip when this checkpoint was finalized: `53ec3a24b4c8ff65bdc899e1a99df5c035f56670` (documentation-only commit after the separately tracked Flame retry changes).
- Main observed during this continuation: `0339f608ea3055254128e7008210a1311838a14d` (untouched).
- Source inspected: `feature/lenya-club-personal-experience`; the feature implementation was ported/reconciled onto the current `development` tree rather than overwriting newer Flame and AI sources. The source branch itself was not modified here.

## Delivered on development

- Added the personal Lenya Club entry and authenticated routes for the club dashboard, Flame idea lab, QR creation, poster studio, and learning games.
- Added the Growth administrator surface for Club levels, settings, badges, game scenarios, and poster templates.
- Added mission XP reward configuration and user-facing XP reward display.
- Added XP ledger/level progression, achievement catalog and awards, inventory and financial scenarios, per-user Flame Lab daily quota reservations, and personal QR/poster storage.
- Connected Club navigation and administration navigation in the existing application sidebar.
- Added locked-private AI conversation support and guarded prompt submission for the Flame Lab.
- Reconciled the current Assistant Composer voice callback contract: quota preflight is applied to recorded and live voice submissions through `onBeforeVoiceSubmit`, while the composer's required callback signature remains unchanged.
- Marked internal QR/poster file endpoints as explicit downloads so the SPA navigation contract continues to reserve full-page navigation for actual external destinations.
- Corrected PHP Pint issues in the Club administrator controller (negation operator formatting, return spacing, and import order).
- Corrected the Assistant 4 stop lifecycle: cancelled response state is already announced inside the assistant message; the global error banner no longer duplicates that same announcement. The browser test now asserts the exact message occurs once.

## Main files changed

- Routes: `routes/web.php`, `routes/growth.php`.
- Navigation and AI: `resources/js/components/app-sidebar.tsx`, `resources/js/components/ai/assistant-chat.tsx`, `resources/js/components/ai/assistant-composer.tsx`, `resources/js/hooks/ai/use-ai-chat.ts`.
- Club pages: `resources/js/pages/club/**`, `resources/js/pages/admin/missions/index.tsx`, `resources/js/pages/missions/index.tsx`.
- Backend: `app/Http/Controllers/LenyaClubController.php`, `app/Http/Controllers/Growth/LenyaClubAdminController.php`, Club models/services/controllers, and the Club database migrations/seed data.
- Tests: `tests/Feature/LenyaClub/**`, `tests/Feature/PlatformMissions/PlatformMissionsAdminConfigurationTest.php`, `tests/Browser/Assistant4/assistant4.browser.test.mjs`.

## Important commits

- `ba1d44b9e5a014e302ebf35d946ee339497c1789` — initial Club feature port.
- `193dc11c52eacc7f85753fad911365a31fde8bac`, `771e5afea8b92fcd8d34f4269913b7d17b723dc8`, `5cab7668d474f1440baecb8fda73fff43ffde002`, `ff6720529ecb024c84db85a6a35d7b10d6d0dbc5`, `fa8a71376b593bd6c5781dd41de530bb9f337eec` — backend/style/route and import corrections.
- `605ae54adec2adcb906b1c32f79c59a404ad4ed1` — preserve voice callback contract and mark download endpoints.
- `134be6d9518fdfa7fd83035383a3247c6c79505e` — remove duplicate stop announcement and harden browser assertion.
- `0f8976af6a674dcf0bb23287d3d3d90db0d36684` — repository Oxfmt formatting of the browser test.
- `e271a8fdb50c8de7fb39f9fb0ba4bec9882ed488` — Assistant 4 cancellation/mobile-history corrections.
- `4eed08c78910b5d28dfd74603fe7b1a3710f0a08` — Windows-safe frontend contract path handling.
- `c94d0a6e1df44f58185f83aee64173b4d53d1b68` — wait for mocked mobile history response before asserting.
- `ec988735c8f012b1c37bc9fcf5fcbe6e9aac48f4` — keep the streamed stop fixture pending until cancellation; this is the exact application/test head validated below.
- `7279d5abf09aa10bea6ec6ef745c0aa77bde640e`, `f697b82523189e20dc095cc2f21dea63a85b82cb`, `53ec3a24b4c8ff65bdc899e1a99df5c035f56670` — checkpoint-only updates after the Club validation.


## Final test status and evidence

All claims in this section apply to the exact application/test snapshot `ec988735c8f012b1c37bc9fcf5fcbe6e9aac48f4`.

- Full CI tests run `50688239558`: SUCCESS.
  - SQLite full Laravel suite: **1,699 tests, 16,872 assertions, 13 skipped**.
  - Purchase-receipt integrity, workflow regression, SQLite migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, production build and SQLite Loyalty regression all passed.
  - Frontend contract subtests: **508 passed, 0 failed**.
  - Static lint: **346 files, no warnings or lint errors**.
- MySQL 8.4 run `50688239528`: SUCCESS.
  - Migrations passed.
  - Complete Laravel suite: **1,698 passed, 1 skipped, 16,271 assertions** (382.78 seconds).
  - Rolling back the latest three migrations and reapplying them passed.
- Assistant 4 browser/accessibility run `50688239508`: SUCCESS — **14/14 browser tests**, Axe page and floating-panel scans, unmocked browser-to-Laravel API, and real action/form approval lifecycle all passed.
- Live Qwen3.5 Persian generation and function-call validation: SUCCESS (job in `50688239558`).
- Live Piper + Faster-Whisper Persian round trip and local WebSocket/replay protection: SUCCESS (`50688239538`).
- Security audit (`50688239499`) and frontend formatter (`50688239525`): SUCCESS.
- No outstanding CI failure remains for the validated Club/Assistant application snapshot `ec988735...`.

### Subsequent concurrent Flame work

After the validated snapshot `ec988735...`, separate Flame retry request-identity work was added to the same `development` branch:
- Implementation: `353a226e2fba3f00f82cebaf59c810fbb50d69c9`.
- Regression contract: `fb794b4512c1ae4395ccaa11a4de4ac167451486`.
- Follow-up checkpoint: `53ec3a24b4c8ff65bdc899e1a99df5c035f56670`.

Those later commits modify the shared AI chat hook and are tracked separately in `docs/DEVELOPMENT_CHECKPOINT.md`. Their validation was still pending/incomplete when this checkpoint was updated; the successful CI results above must not be interpreted as validation of those later Flame retry changes.

## Remaining acceptance

- Owner-side Windows/WAMP visual and local acceptance remains outstanding. The existing `C:\\wamp64\\www\\lenya` checkout was not modified here.
- Before local migrations, review the migration list and preserve/backup the existing local database.
- Smoke-test the Dashboard, Lenya Club, Flame Lab, QR downloads, poster downloads, and learning games after pulling `origin/development`.

## Safety and merge state

- All Club and Assistant 4 implementation/test fixes in this task were committed only to `development`.
- Current `development` tip at checkpoint update: `53ec3a24b4c8ff65bdc899e1a99df5c035f56670`; validated Club/Assistant application/test snapshot: `ec988735c8f012b1c37bc9fcf5fcbe6e9aac48f4`.
- `main` remains at `0339f608ea3055254128e7008210a1311838a14d`; no commit, push, merge, or rebase was performed on `main`.
- No PR or feature branch was merged by this continuation.

**Next action:** perform owner-side Windows/WAMP smoke acceptance after safely reviewing/backing up the local database. Continue the separate Flame retry task from its own checkpoint and verify its own exact-head CI. Do not edit or merge `main`.


## Lenya Club incremental integration — 2026-12-20

- Active branch: `development`.
- Source branch reviewed: `feature/lenya-club-personal-experience`, source HEAD `f222945dad04d96cee5d3dd9fe77fd88d2597ac9`.
- Integration strategy: the source branch was substantially stale/diverged (about 99 commits ahead and 1,733 behind at review time) and overlapped many current development paths. It was **not merged wholesale**. The baseline Club implementation was already on development; only the missing deltas were ported onto the then-current development tree.
- Code integration commit: `a62a8801bd554337e062313d67112917d28a067f` (parent `1249a355ce6f344fecf69e7f2ad1611e064aa0f0`). Frontend formatting follow-up: `7530720feffc5fdaf7b443689debd585f1931807`.
- Integrated: timezone-aware daily/weekly XP periods (ISO Monday) and 365-day local-calendar activity streak; server-verified XP-gated Visi avatars with thresholds following admin-configured levels and safe fallback thresholds; user-scoped recurring mission prioritization/progress values and UI progress bars; privacy-limited aggregate Club analytics and Club admin audit feed; regression tests; Windows/WAMP local acceptance checklist.
- Code files: `app/Ai/Flame/FlameAvatarCatalog.php`, `app/Http/Controllers/Settings/ProfileController.php`, `app/Services/LenyaClub/LenyaClubExperienceService.php`, `app/Http/Controllers/LenyaClubController.php`, `app/Http/Controllers/Growth/LenyaClubAdminController.php`, `resources/js/pages/club/index.tsx`, `resources/js/pages/settings/avatar.tsx`, `resources/js/pages/admin/growth/club/index.tsx`, `resources/css/settings-avatar.css`, `tests/Feature/LenyaClub/LenyaClubExperienceTest.php`, `tests/Feature/Settings/FlameAvatarPreferenceTest.php`, `tests/Frontend/AI/avatar-selection-contract.test.mjs`, and `docs/checkpoints/LENYA_CLUB_LOCAL_ACCEPTANCE.md`.
- The development-only Oxfmt workflow generated the follow-up formatting commit `7530720...`; it reformatted the Club page, avatar settings, admin page, CSS and frontend avatar contract. No formatter-generated application logic change is intended.
- Exact-head CI for `7530720...` at checkpoint time: tests run `50696249009` pending; Operations MySQL run `50696251174` in progress; security audit run `50696253290` queued. Do not claim these passed until completed. Earlier exact-head runs on `a62a880...` were cancelled/replaced when the formatting workflow pushed `7530720...`.
- Local Windows/WAMP visual acceptance has not been run from this environment. Use the checklist in `docs/checkpoints/LENYA_CLUB_LOCAL_ACCEPTANCE.md`; do not run destructive migrations against the existing local database.
- Current development head when this checkpoint was prepared: `7530720feffc5fdaf7b443689debd585f1931807`. Main observed: `0339f608ea3055254128e7008210a1311838a14d`; unchanged. No PR, merge commit, rebase or cherry-pick was performed. Keep `main` untouched.
- Next actions: collect exact-head tests/quality/frontend contracts/build, MySQL 8.4 and security results; repair only proven failures; then perform owner-side WAMP acceptance. Continue development only from the latest `development` tip and keep this checkpoint current.
