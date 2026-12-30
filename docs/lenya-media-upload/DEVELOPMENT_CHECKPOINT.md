# Lenya media upload redesign — development checkpoint

**Status:** Implemented on an isolated feature branch; exact-head CI and browser acceptance remain pending; not approved for merge.

## Git state

- Branch: `feature/lenya-media-upload-redesign`
- Branch creation base: `development` at `c7fd5b59ebac9e8bdcaf0244ff097be2da062822`.
- Latest implementation commit: `9442e1222ec6829960018a79716755a68e7bfbe7`.
- Current observed `development`: `d2a00901e27ed4d6d4bdcab408e4060d1c46102e`; branch is 10 commits ahead / 17 behind. Deliberately not synchronized or rebased.
- `main`: `0339f608ea3055254128e7008210a1311838a14d`, unchanged.
- No PR, merge, rebase or cherry-pick.

## Completed

1. Shared React uploader at `resources/js/components/media/media-upload-zone.tsx` with file batching, drag/drop, type/size checks, duplicate filtering, preview URLs with cleanup, stable preview identity across progress rerenders, removable file queue, progress, error/retry feedback, keyboard focus states and reduced-motion behavior.
2. Shared animated styles in `resources/css/media-upload.css`; imported from `resources/css/app.css`.
3. Growth media library uses up to 20 files per batch, private storage, 10 MB per file, existing shared alt/caption and retention form controls.
4. Article inline images upload as one batch (up to 20) and insert all returned images into Markdown; cover remains single-file (10 MB).
5. Workspace logo variants use the shared single-file uploader (5 MB), with upload progress.
6. Project documents use the shared single-file uploader, preserving the current backend contract (PDF/JPG/PNG/DOCX/XLSX, 20 MB).
7. Growth library and article upload controllers validate each file, check shared quota item-by-item, write audit entries, persist a batch in one transaction attempt, and remove stored files on rollback. Article upload retains its legacy single-file response shape.
8. Added quota validation-key support and four PHP batch/rollback tests.
9. Added `tests/Frontend/Growth/media-upload-experience.test.mjs` to `test:frontend:contracts`.
10. Fixed article Markdown filename/alt escaping, clears stale Growth library file-selection errors, exposes required-state semantically without native validation on a clipped input, and keeps image preview URLs stable during parent rerenders.

## Files changed

- `resources/js/components/media/media-upload-zone.tsx`
- `resources/css/media-upload.css`
- `resources/css/app.css`
- `resources/js/pages/admin/growth/media/index.tsx`
- `resources/js/pages/admin/growth/articles/index.tsx`
- `resources/js/pages/workspaces/branding/edit.tsx`
- `resources/js/pages/workspaces/projects/show.tsx`
- `app/Http/Controllers/Growth/GrowthMediaController.php`
- `app/Http/Controllers/Growth/PlatformArticleAdminController.php`
- `app/Services/Storage/ServerUploadQuota.php`
- `tests/Feature/Growth/GrowthMediaLibraryTest.php`
- `tests/Feature/Growth/PlatformArticlesTest.php`
- `tests/Frontend/Growth/media-upload-experience.test.mjs`
- `package.json`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/lenya-media-upload/DEVELOPMENT_CHECKPOINT.md`

## Commits

- `f6f469ee4b02590e2e4f7211ab4030ef5ef1676b`
- `b65a3cc305dabaf1d3f332e8d7a2f75e74d3d086`
- `3a5e641122a0f0b8125a41e3483816416e914656`
- `cb3de2c8211fa551d08da1a8c6a50f9301c9b675`
- `ea721c8d48a943b37376b935bed1920fc6ae2398`
- `deac22b0fb912f466b1f7bb97b2049ad1526863d`
- `4a7fb74ecb63431cedd25a8365c680803c30e31b`
- `5f8d4285c54a08a4ee0d978a6252011306230474`
- `6308ccb674e75a93fcb7b6ec1a8f38578548cfe0`
- `9442e1222ec6829960018a79716755a68e7bfbe7`

## Tests and verification

- Latest code head: `9442e1222ec6829960018a79716755a68e7bfbe7`.
- Exact code head `9442e1222ec6829960018a79716755a68e7bfbe7`:
  - `security-audit` run `52780679228`: success; Composer and npm dependency audits completed.
  - `operations-mysql` run `52780679212`: in progress at last check; MySQL migration step was still running.
  - `tests` run `52780679172`: pending at last check.
- Earlier security audit on `4a7fb74`, run `52780150026`: success.
- Earlier full SQLite run `52780150143` remained in progress at last poll.
- No latest-exact-HEAD test suite is claimed as passed.
- Local PHP/Node/test/build/TypeScript execution and real browser/screen-reader checks were not available during this session.

## Remaining

1. Verify and record exact-head GitHub Actions results, especially SQLite/MySQL PHP suites and frontend contracts/build.
2. Fix evidence-backed test, formatter or type/build failures.
3. Verify RTL/LTR, mobile/desktop layout, drag/drop, keyboard-only selection/removal, progress/error/retry, and reduced-motion behavior in a real browser.
4. Confirm any additional genuine media-upload entry points before declaring rollout complete.
5. Do not merge this branch until explicit owner approval.
