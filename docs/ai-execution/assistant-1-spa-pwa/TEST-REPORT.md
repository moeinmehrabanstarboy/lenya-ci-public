# Test Report

## Current feature HEAD
`46bb24348d2507c50ec46195ff7c45f6aec02159`

## Latest observed workflow state
| Workflow | Run | Head SHA | State | Result |
|---|---:|---|---|---|
| assistant-1-pwa-browser | 50131875240 | 46bb243 | in progress | Pending |
| assistant-1-pwa-formatter | 50131523295 | 19a655e | completed | Success |
| tests | 50131864904 | 46bb243 | queued | Pending |
| security-audit | 50131869477 | 46bb243 | completed | Success |
| operations-mysql | 50131523184 | 19a655e | in progress | Pending |

## Browser acceptance
- Run `50131523483` passed on functional code SHA `19a655ee1d42b4b1a1794102c4937a7eab7c3109`.
- **13 passed, 0 failed** using Playwright Chromium.
- Covered installable manifest/icons, private response exclusion, offline fallback, no offline mutation replay, IndexedDB user/tenant/workspace isolation, TTL/count limits, cross-tab cleanup, bounded/concurrent cache pruning, legacy entry cleanup, MIME validation and stale HTML cache-hit eviction.
- The later commit `46bb243` only applies Oxfmt formatting to the frontend contract test; Service Worker and browser test files are unchanged.

## Security and formatter
- Security audit run `50131869477` on feature HEAD `46bb243`: success.
- Formatter run `50131523295` on functional code SHA `19a655e`: success.
- Formatter-only commit `46bb243` contains only formatting changes in `tests/Frontend/PWA/pwa-contract.test.mjs`.

## Full application validation
- Current full `tests` workflow on `46bb243` is queued; no result is claimed.
- MySQL 8.4 workflow is still running on `19a655e`; its backend source is unchanged by the formatter-only commit.
- Earlier exact-head CI on SHA `80ac8c6` passed SQLite PHPUnit, MySQL 8.4, security, frontend, build and 7/7 Chromium. Those results do not validate newer code.
- Runtime route inventory artifact generated: 592 route definitions and zero unresolved controller targets.

## Local/device limitations
- No local tests were run in this environment.
- WAMP `127.0.0.1:8000`, Android Chrome install, iOS/iPadOS Safari install and desktop installation/update are not yet owner-device verified.
