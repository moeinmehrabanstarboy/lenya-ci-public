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
