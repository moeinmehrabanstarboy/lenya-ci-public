# Test Report

## Current code SHA
`19a655ee1d42b4b1a1794102c4937a7eab7c3109`

## Current exact-head workflow status
| Workflow | Run | Observed state | Result |
|---|---:|---|---|
| assistant-1-pwa-browser | 50131523483 | in progress | Pending |
| assistant-1-pwa-formatter | 50131523295 | queued | Pending |
| tests | 50131523132 | pending | Pending |
| security-audit | 50131523159 | in progress | Pending |
| operations-mysql | 50131523184 | pending | Pending |

No pass/fail conclusion is recorded for these current-head runs until GitHub reports completion.

## Current source coverage
- Playwright PWA browser suite: 13 test cases in source, including cache bound, concurrent pruning, legacy-entry cleanup, private response exclusion, MIME validation, stale HTML cache-hit eviction, IndexedDB scope/TTL and cross-tab cleanup.
- Frontend PWA contract suite: 12 test cases in source, including expected MIME validation for network and cached asset responses.
- Source test counts are not test execution results.

## Earlier validation and resolved issues
- Code SHA `80ac8c6b692ffb86cd040d474d733ea0f04c3e21` passed SQLite PHPUnit, MySQL 8.4 migrations/full Laravel suite, security audit, frontend lint/contracts/build and 7/7 Chromium PWA cases.
- Later exact-head attempts exposed formatting/regex-literal issues in newly added PWA tests. The browser regex literals were corrected in code SHA `19a655e`; validation is running again on that exact SHA.
- Do not interpret the earlier failed/cancelled runs as current pass results.

## Local/device limitations
- No local tests were run in this environment.
- WAMP `127.0.0.1:8000`, Android Chrome install, iOS/iPadOS Safari install and desktop installation/update are not yet owner-device verified.
