# Test Report

## PWA foundation and static CI
- `730ab8946bad9e52fe338ee1a3bb8072bf782468`: SQLite PHPUnit, receipt integrity, workflow regression, migrations and security passed; static quality failed on six warnings.
- `dad62ed0c7e91719776908d281c574167de7c084`: SQLite suite and related regressions passed; static lint passed; changed-file formatting failed on three PWA files; MySQL 8.4 and security passed.
- Formatter workflow `50120337585` succeeded and pushed `358d3361396304e7d10beb96917480c56e45a37b`.
- `358d3361396304e7d10beb96917480c56e45a37b`: SQLite suite, receipt integrity, workflow regression, migration rollback/reapply, static quality, OpenAPI lint and security passed. Frontend contracts: 416 passed / 1 failed, solely due to the whitespace-sensitive Service Worker registration regex. Build skipped.
- MySQL 8.4 workflow `50120395509` passed migrations, full Laravel suite and rollback/reapply on `358d336`.

## Chromium / IndexedDB acceptance
- Added Playwright tests for manifest/icons, static-only cache, private HTML/API/Inertia cache exclusion, offline fallback, cached static assets, no offline mutation replay, scoped draft CRUD, TTL, count caps and user purge.
- Initial browser test harness was found to reference Node-only helpers from browser-evaluated callbacks; both helpers were moved into browser scope in the current corrective commit.
- Current exact-head Chromium, frontend and security runs must be re-queried before declaring success.

## Environment limitations
- Local tests not run: no mounted repository checkout or local dependencies in this execution environment.
- Actual Android/iOS/Desktop installation and offline acceptance remain outstanding.
