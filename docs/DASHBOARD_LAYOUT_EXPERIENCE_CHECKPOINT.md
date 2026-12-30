# Personal Dashboard Layout Experience — Checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Work branch: `feature/dashboard-layout-experience`
- Base branch: `development`
- Base HEAD: `8d1926e4032d54fe68547ce5e6aa6b07a80e73ed`
- `main` observed at start: `0339f608ea3055254128e7008210a1311838a14d` (untouched).

## Scope and implementation

- Added a dedicated four-dot card-top reorder handle.
- Added touch-pointer card reordering in addition to the existing native drag-and-drop path; keyboard up/down controls remain available.
- Added a separate side handle with two dots. Click/keyboard activation toggles half/full width; pointer dragging across the handle also toggles width.
- Kept per-account persistence through the existing `/settings/preferences/dashboard-layout` endpoint and existing payload.
- Added visual lift/drop/resizing feedback and an animation for width changes.
- Added container queries for the profile card, activity calendar, dashboard insights, active workspace cards and quick-access cards; half-width cards become full-width on narrow screens.
- Preserved existing visibility controls, layout profiles, undo/redo, keyboard alternatives and server-side validation.

## Files changed

- `resources/js/components/dashboard/dashboard-layout-builder.tsx`
- `resources/js/pages/dashboard.tsx`
- `resources/js/lib/locale.ts`
- `resources/css/dashboard-experience.css`
- `resources/css/dashboard-profile.css`
- `resources/css/user-activity-calendar.css`
- `tests/Frontend/Dashboard/dashboard-layout-builder.test.mjs`
- `AGENTS.md`
- `docs/coordination/branch-governance.md`
- `.github/workflows/dashboard-layout-experience.yml`
- This checkpoint.

## Validation

- Focused dashboard layout/profile contracts are registered in the dedicated branch workflow.
- Exact-head GitHub Actions result: pending immediately after the implementation commit; do not claim a pass until the branch-head run completes.
- Local WAMP/PowerShell and browser verification are not available in this GitHub-only work session.
- Repository-wide TypeScript baseline already has unrelated reported errors; no broad type-check pass is claimed here.

## Guardrails and next steps

- No backend route, database schema, authorization or preference payload changes.
- No PR, merge, rebase or cherry-pick.
- `development` and `main` were not changed.
- Next: inspect focused GitHub Actions and repository CI on the exact branch head; fix only failures attributable to this dashboard scope; then append actual results and final commit to `docs/DEVELOPMENT_CHECKPOINT.md`.
