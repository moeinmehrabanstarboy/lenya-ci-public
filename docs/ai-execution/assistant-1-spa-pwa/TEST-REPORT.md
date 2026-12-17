# Test Report

## Current feature HEAD
`85d78e79046b5aec14641c44d4c2ee39d42ffc4c`

## Latest observed workflow state
| Workflow | Run | Tested code SHA | State | Result |
|---|---:|---|---|---|
| assistant-1-pwa-browser | 50131875240 | 46bb243 | completed | Success — 13 passed, 0 failed |
| assistant-1-pwa-formatter | 50131523295 | 19a655e | completed | Success; produced formatter-only commit 46bb243 |
| tests | 50131864904 | 46bb243 | in progress | SQLite PHPUnit currently running; remaining jobs pending |
| security-audit | 50131869477 | 46bb243 | completed | Success |
| operations-mysql | 50131523184 | 19a655e | in progress | MySQL 8.4 suite still running |

The latest code commit `46bb243` only reformatted the PWA frontend contract test after functional code SHA `19a655e`. No backend/PHP source changed between those SHAs.

## Browser acceptance
- Playwright Chromium run `50131875240` on code SHA `46bb243`: **13 passed, 0 failed**.
- Covered installable manifest/icons, private response exclusion, offline fallback, no offline mutation replay, IndexedDB user/tenant/workspace isolation, TTL/count limits, cross-tab cleanup, bounded/concurrent cache pruning, legacy entry cleanup, MIME validation and stale HTML cache-hit eviction.

## Security and formatter
- Security audit run `50131869477` on SHA `46bb243`: success.
- Formatter run `50131523295` on SHA `19a655e`: success; formatter-only commit `46bb243`.

## Full application validation
- Full `tests` workflow run `50131864904` on SHA `46bb243` is in progress. Current quality job has completed route inventory generation/upload and is running the full SQLite PHPUnit suite. Purchase receipt, workflow regression, migration rollback/reapply, frontend contracts, build and loyalty regression steps are pending.
- MySQL 8.4 run `50131523184` on SHA `19a655e` is in progress. Backend source is unchanged after this run's head.
- Runtime route inventory artifact generated: 592 route definitions and zero unresolved controller targets.
- Earlier exact-head CI on SHA `80ac8c6` passed SQLite PHPUnit, MySQL 8.4, security, frontend, build and 7/7 Chromium. Those results do not replace current-head validation.

## Local/device limitations
- No local tests were run in this environment.
- WAMP `127.0.0.1:8000`, Android Chrome install, iOS/iPadOS Safari install and desktop installation/update are not yet owner-device verified.
