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


## Hover-first layout controls — isolated follow-up (2026-12-30)

- Work branch: `feature/dashboard-hover-layout-controls`, created from the latest verified `development` HEAD `9a8701728fbc5b0170bba6ebec8936a3c5999948`.
- Removed the expanded `.dashboard-layout-editor` panel and its edit-mode toggle. Profile selection, compact profile create/delete actions and existing per-account preference storage remain.
- Reorder and resize handles remain mounted on dashboard cards. Desktop reveal is driven by card hover or keyboard focus; mobile reveal uses a 460ms press-and-hold on a non-interactive card surface. Movement before activation cancels the hold to preserve scrolling.
- Keyboard reorder with ArrowUp/ArrowDown and touch pointer drag remain available. Width handle still supports pointer drag and click/keyboard activation.
- Layout changes now auto-save with a 500ms debounce via the existing `/settings/preferences/dashboard-layout` endpoint. No backend, database, routes, permissions or persistence schema changed. Hideable widgets remain manageable through a small per-card visibility control and a compact restore list; the large editor panel stays removed.
- Added Persian/English/Chinese/French/Russian accessibility labels and touch-activation status announcements; removed obsolete editor-only CSS.
- Exact-head focused workflow run `52802453838` on `ec0165b392ee4d3c8c45611b5c7a3fbace6ee89c` ran 21 tests: **20 passed, 1 failed**. The only failure was an outdated assertion in `personal-profile-contract.test.mjs` expecting the previous moveUp/moveDown labels. Corrected in commit `de19a1acaebc69a5ee36ba5d936885206f5e5755`; exact-head rerun has not yet been observed.
- No WAMP/manual browser acceptance has been performed in this session.
- No PR or merge was created. `development` and `main` remain unchanged; `main` observed at `0339f608ea3055254128e7008210a1311838a14d`.


## Hover-first integration synchronization (2026-12-30)

- PR #193, `feat(dashboard): hover-first layout controls and touch activation`, targets `development`.
- The source branch was created from `9a8701728fbc5b0170bba6ebec8936a3c5999948`; concurrent development advanced independently. To avoid a rebase and retain both histories, the feature branch is being synchronized with development using a normal two-parent merge commit.
- Synchronized development snapshot: `0341871b6c5bda6b8cfb74499925fe02c300b759`. `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- Focused contracts previously passed 22/22 and the dependency security audit passed. The full SQLite suite had 4 unrelated exchange-rate fixture errors and 2 failures in IndustryPack/Inventory tests. MySQL 8.4 migrations passed; the full MySQL suite was still in progress at this checkpoint.
- An invalid reduced-motion CSS selector discovered during merge preparation has been fixed. Revalidation will run on the synchronized branch head before PR merge.


## Final merge confirmation (2026-12-30)

- PR #193 closed as merged to `development`.
- Merge commit `032e57bfbc83d038ca212aab65fc22e5197ade2b`; the source branch remains preserved.
- The latest feature-focused dashboard workflow passed 22/22 and the dependency audit passed.
- Full repository SQLite and MySQL runs on the synchronized branch were not yet complete when last checked; prior SQLite failures were outside dashboard files. Manual browser review is still unverified.
