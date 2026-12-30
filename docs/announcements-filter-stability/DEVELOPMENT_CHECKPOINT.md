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

- Focused frontend contract added; it has not been separately executed locally.
- Exact-head implementation commit `c46bc1abe4d8e99a288935f05b71feebbb37f4d9`: Security Audit succeeded (run [52803569807](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52803569807)); Tests run [52803569808](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52803569808) remained pending with no jobs started at last check; Operations MySQL run [52803570682](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52803570682) remained in progress. No full test, build or browser pass is claimed.
- Local TypeScript/build/browser checks were not performed.
- Development advanced from base `27571283c722c3f772bd6a4264f29f52534d015d` to `23909dc0819917e3171b2b41f6a1f9ba4126468b` after branch creation (19 commits ahead). The current file comparison shows no overlap with the announcement page or contract test. This branch has not been synchronized, rebased or merged.

## Next action

Inspect exact-head GitHub Actions, repair only feature-scoped findings, and update both checkpoints with the verified results. Keep `main` untouched and do not merge without explicit authorization.
