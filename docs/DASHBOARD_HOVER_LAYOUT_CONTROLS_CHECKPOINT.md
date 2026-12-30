# Dashboard Hover & Touch Layout Controls — Checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Work branch: `feature/dashboard-hover-layout-controls`
- Base branch: `development`
- Base HEAD: `9a8701728fbc5b0170bba6ebec8936a3c5999948`
- `main` observed unchanged at `0339f608ea3055254128e7008210a1311838a14d`.

## Scope and implementation

- Removed the large `.dashboard-layout-editor` panel and its customize/edit-mode toggle. The dashboard remains directly interactive.
- Desktop layout handles are hidden by default and fade in when a card is hovered or focused. Keyboard focus also exposes the handles.
- On touch devices, pressing and holding a non-interactive area of a card for 460ms reveals its drag/resize controls. A movement threshold cancels the hold so ordinary scrolling remains natural.
- Preserved four-dot pointer/touch reordering, side-handle half/full width switching, keyboard reorder alternatives, focus states, reduced-motion behavior and live status announcements.
- Kept the profile selector and compact profile creation/deletion actions in the toolbar.
- Layout edits are automatically persisted with a 500ms debounce using the existing `/settings/preferences/dashboard-layout` endpoint. No backend, database, route, permission or preference schema changed.
- Added translated accessible labels and long-press announcements for Persian, English, Chinese, French and Russian.
- Removed obsolete CSS for the deleted editor panel. Added compact hidden-card restore menu styling and the per-card visibility handle, with desktop hover/keyboard focus and mobile hold activation.

## Changed files

- `resources/js/components/dashboard/dashboard-layout-builder.tsx`
- `resources/css/dashboard-experience.css`
- `resources/js/lib/locale.ts`
- `tests/Frontend/Dashboard/dashboard-layout-builder.test.mjs` (16 layout contracts, including hidden-card recovery)
- `tests/Frontend/Dashboard/personal-profile-contract.test.mjs`
- `.github/workflows/dashboard-layout-experience.yml`
- `docs/DASHBOARD_LAYOUT_EXPERIENCE_CHECKPOINT.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- This checkpoint file.

## Validation

- Initial focused workflow [52802453838](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52802453838): **20 passed / 1 failed**, due to a stale assertion for the previous moveUp/moveDown editor buttons.
- Corrected focused workflow [52802637850](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52802637850): **21 passed / 0 failed**. After the visibility recovery controls and touch-pointer refinements, exact-head focused workflow [52803809404](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52803809404) passed **22/22**. Dependency security audit [52803809171](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52803809171): **success**.
- Full repository Tests [52803809589] and Operations MySQL [52803809424] remain in progress at the latest observation; migrations on MySQL 8.4 have passed, but the full Laravel suite and rollback/reapply checks have not yet completed. No whole-suite pass is claimed.
- WAMP/manual browser and mobile-device acceptance have not been performed in this session. No browser pass is claimed.

## Guardrails and next action

- All work remains on `feature/dashboard-hover-layout-controls`, based on the verified development snapshot.
- `development` and `main` were not modified. No PR, merge, rebase, cherry-pick or branch deletion was performed.
- Current development verification: HEAD is `fb65ca39eddf754dffad4951d70f19973e8f3b9a`, 22 commits beyond this branch's base. The branch remains isolated at merge-base `9a8701728fbc5b0170bba6ebec8936a3c5999948`; no sync or rebase was performed.
- Next: record final full-suite / MySQL conclusions when those runs finish, then hand off local pull/test instructions.
