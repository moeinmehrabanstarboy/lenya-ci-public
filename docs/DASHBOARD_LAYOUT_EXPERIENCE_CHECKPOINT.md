# Personal Dashboard Layout Experience — Checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Work branch: `feature/dashboard-layout-experience`
- Validated implementation commit: `81e05bc45d67efb4fdb031fbeb389c573ae3581c`
- Base branch: `development`
- Base HEAD: `8d1926e4032d54fe68547ce5e6aa6b07a80e73ed`
- `main` observed unchanged at: `0339f608ea3055254128e7008210a1311838a14d`.

## Implemented

- Replaced the old one-piece grip with a dedicated four-dot top-corner card handle for reordering. Mouse drag/drop and touch-pointer reorder are supported, with selected/drop animation and live status feedback.
- Added a two-dot side handle for half/full width. Horizontal drag switches width; click and keyboard activation remain available. The side target has a minimum 44px touch area.
- Preserved existing per-account preference persistence through `/settings/preferences/dashboard-layout`, existing payload, profiles, hide/show, undo/redo and keyboard up/down controls.
- Added container-query responsive behavior for profile details/achievements, activity-calendar stats and toolbar, onboarding steps, insight cards, active workspaces and quick access. Half-width dashboard cards become full-width at narrow viewport sizes.
- Updated the editor hint in all five supported languages.
- Kept changes presentation-focused: no database, route, permission, preference schema or backend behavior changes.

## Changed files

- `.github/workflows/dashboard-layout-experience.yml`
- `AGENTS.md`
- `docs/coordination/branch-governance.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/DASHBOARD_LAYOUT_EXPERIENCE_CHECKPOINT.md`
- `resources/js/components/dashboard/dashboard-layout-builder.tsx`
- `resources/js/components/progressive-onboarding-checklist.tsx`
- `resources/js/pages/dashboard.tsx`
- `resources/js/lib/locale.ts`
- `resources/css/dashboard-experience.css`
- `resources/css/dashboard-profile.css`
- `resources/css/user-activity-calendar.css`
- `tests/Frontend/Dashboard/dashboard-layout-builder.test.mjs`
- `tests/Frontend/Dashboard/personal-profile-contract.test.mjs`

## Validation

- Focused GitHub Actions workflow: `Personal dashboard layout experience`, run [52795979127](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52795979127) — **success** on implementation commit `81e05bc`.
- Command: `node --test tests/Frontend/Dashboard/dashboard-layout-builder.test.mjs tests/Frontend/Dashboard/personal-profile-contract.test.mjs`.
- Result: **18 passed, 0 failed**.
- Repository-wide `tests` workflow on this exact commit: `pending` / `pending`.
- Security audit on this exact commit: `completed` / `success`.
- Operations MySQL on this exact commit: `in_progress` / `pending`.
- No local WAMP/PowerShell browser session was available; no manual browser pass is claimed.

## Integration status

- PR #188 targets `development` and the latest development history has been incorporated as a two-parent merge commit on the feature branch.
- Focused test run 52795979127 passed: 18/18. Security audit run 52795979172 succeeded.
- Repository Tests run 52795979125 and Operations MySQL run 52795979148 were in progress at sync time.

## Guardrails and next step

- The work remains available on `feature/dashboard-layout-experience` as the preserved source/audit branch; PR #188 is the authorized integration path.
- `development` and `main` were not modified; no PR, merge, rebase or cherry-pick was performed.
- Recheck the remaining repository-wide workflows when they complete; fix only confirmed regressions attributable to this branch.
