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
- Removed obsolete CSS for the deleted editor panel.

## Changed files

- `resources/js/components/dashboard/dashboard-layout-builder.tsx`
- `resources/css/dashboard-experience.css`
- `resources/js/lib/locale.ts`
- `tests/Frontend/Dashboard/dashboard-layout-builder.test.mjs`
- `tests/Frontend/Dashboard/personal-profile-contract.test.mjs`
- `.github/workflows/dashboard-layout-experience.yml`
- `docs/DASHBOARD_LAYOUT_EXPERIENCE_CHECKPOINT.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- This checkpoint file.

## Validation

- Focused workflow run [52802453838](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52802453838) on commit `ec0165b392ee4d3c8c45611b5c7a3fbace6ee89c`: 21 tests executed, **20 passed / 1 failed**. Failure was an outdated dashboard contract assertion that still expected the old moveUp/moveDown buttons.
- Updated the stale assertion to verify ArrowUp/ArrowDown keyboard alternatives in commit `de19a1acaebc69a5ee36ba5d936885206f5e5755`. Exact-head rerun is pending / not yet observed.
- WAMP/manual browser and mobile-device acceptance have not been performed in this session. No browser pass is claimed.

## Guardrails and next action

- All work remains on `feature/dashboard-hover-layout-controls`, based on the verified development snapshot.
- `development` and `main` were not modified. No PR, merge, rebase, cherry-pick or branch deletion was performed.
- Current development verification: HEAD is now `068f2310a74acbc8da01f7727ea6c8f34b5496a2`, two commits beyond this branch's base; preserve those independent changes and do not synchronize or rebase this feature without owner instruction.
- Next: verify the corrected focused workflow, address any remaining scope-specific failures, and hand off local pull/test instructions.
