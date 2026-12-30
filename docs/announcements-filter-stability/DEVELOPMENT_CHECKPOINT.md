# Announcements inbox card stability checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Feature branch: `feature/announcements-filter-card-stability`
- Base branch: `development`
- Base commit: `27571283c722c3f772bd6a4264f29f52534d015d`
- Main observed: `0339f608ea3055254128e7008210a1311838a14d` (untouched)
- Integration/PR: none; no merge authorized.

## Scope and implementation

- Keep announcement card geometry stable while switching between all, unread and archived filters.
- Reserve the same action-column footprint for read and unread cards; use an accessible-hidden placeholder when mark-as-read is unavailable. On narrow screens, metadata badges wrap inside a reserved area.
- Reserve consistent title, metadata, body and timestamp space; allow full title and body content to remain visible without clamping.
- Track Inertia filter requests and expose `aria-busy`; prevent repeated view/category/search submissions during a pending filter visit.
- Preserve full announcement data, recipient scoping, pagination, per-item read/archive behavior and translations.

## Files changed

- `resources/js/pages/announcements/index.tsx`
- `tests/Frontend/Announcements/contract.test.mjs`
- `AGENTS.md`
- `docs/coordination/branch-governance.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/announcements-filter-stability/DEVELOPMENT_CHECKPOINT.md`

## Validation

- Added a focused frontend contract for stable card dimensions, responsive metadata, non-truncated content, reserved action slot and filter busy-state.
- Local Node tests, TypeScript, production build and browser visual checks have not been executed in this environment.
- Exact-head CI results must be inspected before describing validation as passed.

## Next action

Inspect exact-head GitHub Actions, repair only feature-scoped findings, and update both checkpoints with the verified results. Keep `main` untouched and do not merge without explicit authorization.
