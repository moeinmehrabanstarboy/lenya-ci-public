# Dashboard Hover & Touch Layout Controls — Checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Work branch: `feature/dashboard-hover-layout-controls`
- Base branch: `development`
- Original base HEAD: `9a8701728fbc5b0170bba6ebec8936a3c5999948`
- Integration sync target HEAD: `0341871b6c5bda6b8cfb74499925fe02c300b759`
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

- Initial focused workflow [52802453838](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52802453838): **20 passed / 1 failed**, due to a stale assertion for previous moveUp/moveDown editor buttons.
- Corrected focused workflow [52802637850](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52802637850): **21 passed / 0 failed**. Latest focused workflow before branch synchronization [52803809404](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52803809404): **22/22 passed**. Security audit [52803809171](https://github.com/moeinmehrabanstarboy/lenya-ci-public/actions/runs/52803809171): **success**.
- Full SQLite suite [52803809589]: **2,420 tests, 28,156 assertions, 4 errors, 2 failures**. Reported errors are missing EUR/USD and JPY/USD exchange-rate fixtures in Financial/Operations tests; the two failures are IndustryPackRegistry expectation drift and Inventory FEFO traceability. No dashboard file is in those failure traces.
- MySQL 8.4 migrations in [52803809424] passed; the complete MySQL suite and rollback/reapply checks were still running at the last observation.
- During merge preparation, an invalid reduced-motion CSS selector left by editor-style removal was found and corrected. The synchronized branch will re-run focused validation.

- WAMP/manual browser and mobile-device acceptance have not been performed in this session. No browser pass is claimed.

## Guardrails and next action

- PR #193 was merged into `development` on 2026-12-30 with merge commit `032e57bfbc83d038ca212aab65fc22e5197ade2b`.
- Its parents are development `27d8235161c6be229f0355ae9208926752f898db` and feature `69b716631ff538825714b3caf700f3bda15b4aaf`. The branch was synchronized through normal merge commits; no rebase or cherry-pick.
- Focused dashboard workflow on synchronized feature head: 22/22 passed. Security audit passed. Broad SQLite/MySQL workflows remained in progress at the latest observation; the previous SQLite run showed unrelated Finance/Operations exchange-rate, IndustryPack and Inventory fixture failures.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`. The source feature branch is preserved.


## Final integration result

- PR #193 merged to `development`: https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/193
- Merge commit: `032e57bfbc83d038ca212aab65fc22e5197ade2b`.
- Focused dashboard contracts on the synchronized source head `69b716631ff538825714b3caf700f3bda15b4aaf`: **22/22 passed**. Security audit: **success**.
- Full SQLite and MySQL runs on the synchronized source head were still in progress when last inspected; previous full SQLite run reported four exchange-rate fixture errors and two unrelated IndustryPack/Inventory failures. No full-suite pass is claimed.
- Source branch preserved. `main` remains untouched.
