# Dashboard Background Manager — Development Checkpoint

- Date: 2026-12-31
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Branch: `development`
- Base commit: `54014f10399a6e6764d1a1e86ed329a791bfeda6`

## Scope
A platform-admin-only dashboard background manager for the Paper Mesh Gradient. Admin controls apply globally to all dashboards.

## Controls
- Presets: Default, Ink, Purple, Beach, and Custom.
- Palette: 2–6 colors with live color inputs.
- Shader: speed, scale, distortion, swirl.
- Grain: grainMixer and grainOverlay.
- Transform: offsetX, offsetY and rotation.
- Enable/disable and live preview.
- WebGL pixel budget and fallback behavior remain fixed safeguards.

## Security and persistence
- Both read/write routes live inside the existing `EnsureGrowthPlatformAdmin` route group.
- Settings are stored as one platform-wide JSON configuration and record the admin user who last changed them.
- Dashboard requests receive normalized stored settings, with safe defaults before migration.
- Server validates six-digit hex colors and bounded numeric parameters.

## Validation
- PHP feature tests and frontend source contract tests added.
- Local PHP / Node / TypeScript / Vite / browser tests have not been executed in this GitHub editing session.
- Exact-commit GitHub Actions and owner-side WAMP visual review remain required.

## Git
- Only `development` is targeted.
- `main` remains unchanged.
- No merge, rebase, force-push, or branch deletion.


## Full-viewport dashboard background correction — 2026-12-31

- Base: `development` at `2e839123b78c34745a01232735b8b6b0539719e2`; `main` observed at `0339f608ea3055254128e7008210a1311838a14d` and left untouched.
- Moved the configured Paper Mesh Gradient from the dashboard page's content subtree to the authenticated application shell. It now fills the viewport below the complete workspace shell, including the top navigation, breadcrumb row, sidebar and main content.
- Removed opaque shell surfaces on the dashboard route only: top navigation, breadcrumb context, sidebar plate and workspace/main canvases now remain transparent over the shader. Dashboard content cards and controls keep their own Liquid Glass surfaces.
- The dashboard main content is now full-width, with no `max-w-7xl` inset, outer padding, or rounded white frame. The inner dashboard spacing remains intact.
- Reduced the full-screen wash so configured mesh colors remain visible. Admin preview positioning and other application routes are unchanged.
- Added source contracts for viewport positioning, stacking order, transparent chrome and the full-width main canvas.
- Validation in this GitHub editing session: source changes and assertions were statically checked while preparing the commit; Node frontend contracts, TypeScript, Vite build and browser/WAMP visual rendering have **not** been executed here.
- Next local validation: `npm run test:frontend:contracts`, `npm run types:check`, `npm run build`; visually inspect `/dashboard` in light/dark mode and reduced-motion mode.
- No database, routes, authorization, or persisted background configuration changed. No merges were performed.


## CI status update — 2026-12-31

- Focused frontend test workflow for code commit `caca892ab5d1ad4a27ead73afdf6eb959bcb376f`, run `52979186761`: pending; GitHub had not exposed job results at the last poll.
- Operations MySQL workflow `52979186732`: migration step completed successfully; full Laravel suite still in progress; rollback/reapply step pending.
- Frontend format workflow `52979186705`: success.
- Security audit `52979186840`: success.
- No successful result is yet recorded for the frontend contract suite, TypeScript validation, Vite build, or real-browser/WAMP visual inspection.
- Last branch verification before this note: `development` `a4d5b229ee46d087f151a0c080a7f76e870072b3`; `main` `0339f608ea3055254128e7008210a1311838a14d` (untouched).


## MySQL 8.4 persistence fix — 2026-12-31

- Root cause: the migration declared `id` as an unsigned primary key without auto-increment. MySQL rejected the dashboard settings Eloquent insert with error 1364 (field `id` has no default value).
- Fixed in commit `7b648e19f24db9f804326a40654901970a386639`: the migration now uses Laravel's auto-incrementing `$table->id()`. The existing singleton controller behavior continues to target row ID 1, and direct Eloquent create now receives an ID on MySQL.
- Regression coverage already exists in `PlatformBackgroundSettingsTest::test_dashboard_receives_saved_global_background_configuration`, which creates the setting through Eloquent; run it in MySQL 8.4 as part of the exact-head suite.
- Prior MySQL 8.4 run `52948930541` on older HEAD `2e839123...` had 2426 passes, 3 skips and this one failure; the three latest migrations rolled back and reapplied successfully. This is historical evidence, not a pass for the fix.
- Next: verify exact-head MySQL and SQLite/quality, migration rollback/reapply, frontend contract tests, TypeScript and production build. Owner-side WAMP visual acceptance remains separate.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`; no merge, rebase, PR or release.


## UI styling recovery — 2026-12-31

- User reported the authenticated interface rendered as an unstyled white page after the full-viewport shell layer change.
- The unvalidated shell-level shader mount and global chrome transparency overrides were reverted. The known page-scoped dashboard shader placement and standard app-content / Liquid Glass shell styles are restored.
- The dashboard background is again limited to the dashboard content area while the full-shell version is redesigned; do not claim viewport-wide coverage at this checkpoint.
- Follow-up validation required: exact-commit TypeScript, frontend contracts, Vite production build and WAMP browser inspection. The previous full-shell CI was still pending and is not acceptance evidence.
- All changes remain on `development`; `main` is untouched.


## Styling recovery — exact baseline restored (2026-12-31)

- Restored `resources/js/components/app-shell.tsx` to its pre-integration content (blob `b787e53291a1f902f0e91f15c43c920f85e70f5b`).
- Restored the authenticated app chrome stylesheet `resources/css/liquid-glass-shell.css` to its previous blob `c86e7f8b58898e89138f0f45a9c096697c323ef6`, and dashboard stylesheet `resources/css/liquid-glass-dashboard.css` to `312793e420f6800a3b106ff6bc1817be138322bd`.
- Restored `resources/js/components/app-content.tsx` to blob `7c23dd0bac0667ce4caa8f94660aef6cc1e14511`; dashboard-specific outer padding, max-width, and rounded-frame overrides were removed.
- Restored page-scoped shader rendering in `resources/js/pages/dashboard.tsx`. The full-viewport AppShell integration is deferred.
- Focused mesh contract was updated and manually formatted. Oxfmt workflow `52980747481` succeeded for the source-test revision; security audit `52980747485` succeeded. Full tests, TypeScript, Vite build and browser visual acceptance remain pending.
- Recovery commit sequence: `ff0fe9a412d9f94998b2d76fd7d788c6ce05452d`, `6872f6896ea592412a6e653a191336a854926ece`, `629608b34473e4bf744eb081b359db82025a4b4d`, `1df63ae27f1299703a38da28ca014ac0d494d090`, `3a9685100ffdef6a0f935e4496c3303ad308047e`, `759c8f7fd938e1384da867a2afa25fe6f23403e8`, `dd18be8a7193ed732d577210e9069d293e65f32f`, `628c8ef1e2f37320b3a73e7831eb483815ffea13`, `9b0fc27f36bc8c453f0d65aa3ef038b5406fbc0c`, `7eafeec5e8d8a740ba94bfde66ed7308af16e854`.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`; no merge, rebase, or release.
