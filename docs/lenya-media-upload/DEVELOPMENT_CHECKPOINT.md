# Lenya Media Upload Experience — Development Checkpoint

Updated: 2026-12-30

## Branch and safety boundary

- Branch: `feature/lenya-media-upload-experience`
- Latest code commit before this checkpoint: `964573228e148aa7823102d4b3077e77e49224a1`
- Base: `development` at `562fb266cafbcb5f0030560cf11c60b2f7a615da`
- Current observed `development`: `c7fd5b59ebac9e8bdcaf0244ff097be2da062822` (30 commits ahead of this branch).
- Current observed `main`: `0339f608ea3055254128e7008210a1311838a14d`; untouched.
- No sync, rebase, cherry-pick, PR, merge or update to `main` was performed. Owner permission is required for those actions.

## Completed

- Registered the authorized workstream in `AGENTS.md` and `docs/coordination/branch-governance.md`.
- Created `resources/js/components/media/media-upload-zone.tsx`: accessible single/multi-file picker, drag/drop, validation, previews, file queue, remove/retry, upload status/progress and object URL cleanup.
- Created `resources/css/media-upload.css` and imported it from `resources/css/app.css`: drag glow/shimmer, hover motion, staggered file entrance, preview/progress motion, responsive behavior, focus-visible and reduced-motion handling.
- Integrated the shared component into:
  - Growth Media Library: multi-file batches, max 20, JPG/JPEG/PNG/WebP/PDF, 10 MB each.
  - Growth article inline media: multi-file batches, max 20, image formats; inserts returned media in one Markdown update.
  - Growth article cover: single-file choice.
  - Workspace logo for each selected variant: single-file choice, 5 MB cap.
- Extended both Growth upload controllers for atomic private batch persistence, per-file validation, audit rows, shared upload quota, rollback file cleanup and preserved single-file response/route compatibility.
- Extended `ServerUploadQuota::assertCanStore` with an optional validation error key for per-file messages.
- Limited media transactions to one DB attempt so an automatic deadlock retry cannot duplicate stored local objects; users can retry a surfaced failed upload.
- Added PHP feature coverage for multi-upload, private storage, audit, quota rejection and batch rollback; added three Node frontend contract checks and registered them in the frontend contracts command.
- Alt text defaults to each image filename for article inline batches.

## Commits

- `278d623f77c3a62aa76815d87722bb3f9b50e0b1`
- `838694f14a2b3f891ad25c4fcaa3666185b18342`
- `b421e84df4afb00b75bb45c641e6046cafdd932e`
- `1780ad6e4323c1dc4783cea14aa263baa4122b98`
- `487b181ecc589d92c6cf3dcafb97a087cbc3954b`
- `964573228e148aa7823102d4b3077e77e49224a1`

## Files changed

`AGENTS.md`, `docs/coordination/branch-governance.md`, `resources/js/components/media/media-upload-zone.tsx`, `resources/css/media-upload.css`, `resources/css/app.css`, `resources/js/pages/admin/growth/media/index.tsx`, `resources/js/pages/admin/growth/articles/index.tsx`, `resources/js/pages/workspaces/branding/edit.tsx`, `app/Http/Controllers/Growth/GrowthMediaController.php`, `app/Http/Controllers/Growth/PlatformArticleAdminController.php`, `app/Services/Storage/ServerUploadQuota.php`, `tests/Feature/Growth/GrowthMediaLibraryTest.php`, `tests/Feature/Growth/PlatformArticlesTest.php`, `tests/Frontend/Growth/media-upload-experience.test.mjs`, `package.json`.

## Test status

- Added PHP tests:
  - `test_growth_admin_can_upload_multiple_private_media_files_in_one_batch`
  - `test_growth_media_batch_rolls_back_all_files_when_shared_quota_is_exceeded`
  - `test_article_inline_media_upload_accepts_a_batch_and_keeps_each_asset_private`
  - `test_article_inline_media_batch_uses_shared_quota_and_rolls_back_partial_storage`
- Added three Node frontend contracts and included the file in `test:frontend:contracts`.
- Exact-head security audit run `52775738704`: **success**.
- Exact-head Tests run `52775738620`: **pending**.
- Exact-head MySQL 8.4 run `52775738568`: **queued**.
- Full PHP/Node/browser tests have not yet been claimed as passed; local CLI and physical screen-reader runs were not available.

## Next steps

1. Review exact-head CI runs and logs; fix confirmed defects only.
2. Test RTL/LTR, responsive layout, error/retry, drag/drop, keyboard and screen-reader behavior.
3. Check any remaining real file-upload entry points before declaring the rollout complete.
4. Wait for explicit owner approval before PR, sync, rebase or merge.


## Verification update — 2026-12-30

- Current code head before this checkpoint update: `891ab1cd15e533bf6ddbb49845bd7b51ddb0c0f3`.
- Latest code follow-up: workspace logo input remains required; indexed Laravel batch errors `files.N` are exposed in the Growth uploader; Growth form explains that alt text and caption are shared across the batch.
- UI media scope audit: Growth Media Library, Growth article inline and cover images, and Workspace branding logos are the user-facing media upload surfaces found. Profile avatars use preset assets; bank CSV is a financial-data import rather than a media uploader.
- `security-audit` for `891ab1c`, run `52776229551`: **success**.
- `tests` for `891ab1c`, run `52776229546`: **in progress** (full SQLite PHPUnit stage).
- MySQL 8.4 run `52775738568` for code head `9645732`: **in progress**; subsequent changes in `891ab1c` are front-end only.
- Previous SQLite run on `487b181`: 2,410 tests, 27,901 assertions, 4 errors, 1 failure, 37 skipped. Errors were unrelated missing dated EUR/USD and JPY/USD exchange rates in Financial/Operations tests; failure was an unrelated FEFO inventory traceability partial-return assertion. No affected Financial/Operations file is in this workstream's diff. This is not proof those failures exist on the latest development branch.
- Previous frontend contracts on `487b181`: 11/11 passed. Latest code rerun is still pending.
- No local browser or real screen-reader acceptance has been performed.
- Current branch compares 8 commits ahead / 30 behind `development`; no sync or rebase. `main` SHA remains `0339f608ea3055254128e7008210a1311838a14d`.
