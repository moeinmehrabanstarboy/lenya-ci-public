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

## Integration and CI continuation — 2026-12-30

- Pull request #191 is open, targeting `development`; no merge has occurred.
- Normal merge synchronization commits: `5b4c3bef407dcd424ab9f227e5b8bc4eeeaf6030` (development `7a9866ce1782c1b87c95cca8a73228bb20432853`) and `15b2e5ab92c5e97998e3508a2dd7a03d71dcc6f0` (development `0341871b6c5bda6b8cfb74499925fe02c300b759`). The latest synchronization manually reconciled the concurrently updated root checkpoint.
- Latest development observed after synchronization: `27d8235161c6be229f0355ae9208926752f898db`. Two commits since the synchronized base modify Missions / BusinessTaskCard paths; no announcements implementation/test overlap was found.
- Security Audit on exact implementation/integration SHA `15b2e5ab92c5e97998e3508a2dd7a03d71dcc6f0` succeeded on push run `52806408615` and PR run `52806418373`.
- Tests on that exact head remained pending (push `52806408449`, PR `52806418343`); MySQL was in progress (push `52806408447`, PR `52806418329`). Do not claim suite, build or browser validation as passed.
- `main` remains `0339f608ea3055254128e7008210a1311838a14d`. PR #191 is not merged.
- Next: verify the latest PR-head Tests and MySQL workflows, then merge only after required checks pass.


## Integration completed — 2026-12-30

- PR #191 (`feature/announcements-filter-card-stability` → `development`) was merged at 2026-12-30 17:57:10Z.
- Merge commit / development HEAD at merge: `cf3951db9e5191c0a7125f04fc69f492ff5fd886`.
- Final source branch head: `ccf93f45737af6b5ca8ce6303e400ca50534de3b`; source branch is preserved.
- Stable card geometry and accessible filter-loading behavior are verified present in `development`; the added frontend contract is also present.
- Exact merge-commit CI was pending/queued at last check: Tests `52807679915`, MySQL `52807679951`, Frontend Format `52807679903`, UX browser acceptance `52807679861`, Security Audit `52807686676` / `52807679851`. No complete validation pass is claimed.
- No manual WAMP/browser acceptance performed.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`.
- This post-merge section supersedes prior notes stating that the PR is open or must not be merged absent authorization. The owner explicitly authorized the merge in the follow-up instruction.
