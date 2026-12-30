# Personal Dashboard Layout Experience — Final Checkpoint

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Feature branch retained: `feature/dashboard-layout-experience`
- Final feature sync commit: `ca4a31f09f03989d893f88fbf67691aee05a77c2`
- Pull request: [#188 — Improve personal dashboard drag-and-resize layout](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/188)
- PR status: **merged** on 2026-12-30.
- Development merge commit: `57c88a6521120663ffcd4c916bdf45dc71ea0029`
- Merge parents: latest development `d92b5e84cb37ec1c1add51885fe45ddd4e351f79`, feature sync `ca4a31f09f03989d893f88fbf67691aee05a77c2`.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`.

## Delivered

- Four-dot card-top reorder handle with animated selected/drop feedback, mouse drag/drop and touch-pointer reorder.
- Separate two-dot side handle for half/full width, supporting horizontal drag, click and keyboard activation; touch target minimum is 44px.
- Container-query responsive behavior for profile details and achievements, activity calendar, onboarding steps, insights, active workspaces and quick access.
- Half-width dashboard cards collapse to full width on narrow viewports.
- Existing per-account preferences endpoint and payload, profiles, hide/show, undo/redo and keyboard ordering remain intact.
- No backend, database, route, authorization or preference-schema change.

## Files integrated

- `.github/workflows/dashboard-layout-experience.yml`
- `AGENTS.md`
- `docs/coordination/branch-governance.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- This checkpoint.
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

- Focused dashboard workflow [52795979127](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52795979127): **18 passed, 0 failed** on functional commit `81e05bc45d67efb4fdb031fbeb389c573ae3581c`.
- Security audit [52795979172](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52795979172): success on the same functional code commit.
- Repository-wide Tests [52795979125] on that feature commit: failed before frontend contracts/build. PHPUnit ran 2,409 tests / 27,883 assertions; 4 unrelated Financial/Operations exchange-rate fixture errors (missing EUR/USD and JPY/USD rates) and 1 unrelated FEFO inventory traceability failure. No changed dashboard/backend file appears in these failures.
- Post-merge Tests [52797589219], Operations MySQL [52797589106], Security Audit [52797598907 / 52797589113], and UX browser acceptance [52797589121] were queued/pending at checkpoint time. Do not mark them passed until their exact merge-commit runs complete.
- WAMP/manual browser review is not available in this session and remains unverified.

## Integration

- PR #188 was merged to `development` with a normal two-parent merge commit.
- The feature branch remains preserved as source/audit history at `ca4a31f09f03989d893f88fbf67691aee05a77c2`.
- The concurrent Docs loading experience and its checkpoints/governance entries were retained during conflict resolution.
- `development` is integrated at `57c88a6521120663ffcd4c916bdf45dc71ea0029`; `main` remains untouched.
