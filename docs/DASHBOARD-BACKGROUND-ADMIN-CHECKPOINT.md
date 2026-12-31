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
