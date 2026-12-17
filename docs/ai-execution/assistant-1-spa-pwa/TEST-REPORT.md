# Test Report

## PWA foundation commit `730ab8946bad9e52fe338ee1a3bb8072bf782468`
- SQLite PHPUnit suite: success.
- Purchase receipt integrity: success.
- Workflow regression: success.
- SQLite migration rollback/reapply: success.
- Security audit: success.
- Static quality: failed due six warnings (unused type alias + five node:test promise warnings); fixed in the next commit.
- Frontend contract tests/build: skipped because static quality exited nonzero.

## Scoped IndexedDB draft-store commit `dad62ed0c7e91719776908d281c574167de7c084`
- SQLite PHPUnit suite and related receipt/workflow/migration steps: success.
- Static lint/check: success.
- Changed-file formatting: failed on three PWA files; formatter workflow subsequently corrected those files.
- Security audit: success.
- MySQL run `50119115324`: success.
- Frontend contracts/build: skipped because formatting returned nonzero.

## PWA formatter commit `358d3361396304e7d10beb96917480c56e45a37b`
- Formatter workflow `50120337585`: success.
- SQLite PHPUnit, receipt integrity, workflow regressions, migrations: success.
- Static lint/format: success.
- OpenAPI lint: success.
- Security run `50120399500`: success.
- Frontend contract suite: 416 passed / 1 failed. The only failure was a regex expecting `navigator.serviceWorker.register` on one line; Oxfmt correctly split the chained call across lines. Assertion updated to allow whitespace between `serviceWorker` and `.register`.
- Frontend build skipped because the contract command exited nonzero.
- MySQL 8.4 run `50120395509`: success for migrations, full Laravel suite and migration rollback/reapply.

## New real-browser coverage
- Added Playwright Chromium tests for install manifest/icons, static-only cache, private HTML/API/Inertia cache exclusion, offline fallback, cached static asset access, no offline mutation replay, IndexedDB scope-separated CRUD, count/TTL limits and user purge.
- Exact-head browser workflow and corrected frontend suite must complete before marking acceptance passed.

## Environment limitations
- Local tests not run: no mounted repository checkout or local dependencies in this execution environment.
- Actual Android/iOS/Desktop installation and offline acceptance remain outstanding.
