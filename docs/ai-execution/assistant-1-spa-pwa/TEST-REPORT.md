# Test Report

## Current feature HEAD
`e824345a993198ce8fdf17843b9d2d1529cf774d`

## Current exact-head workflow status
| Workflow | Run | Observed state | Result |
|---|---:|---|---|
| assistant-1-pwa-browser | 50130561598 | queued | Pending |
| assistant-1-pwa-formatter | 50130561605 | queued | Pending |
| tests | 50130561679 | pending | Pending |
| security-audit | 50130561927 | queued | Pending |
| operations-mysql | 50130561942 | pending | Pending |

No pass/fail conclusion is recorded for these current-head runs until GitHub reports completion.

## Current source coverage
- Playwright PWA browser suite: 12 test cases in source, including cache bound, concurrent pruning, legacy-entry cleanup, private response exclusion, IndexedDB scope/TTL and cross-tab cleanup.
- Frontend PWA contract suite: 12 test cases in source, including expected MIME validation before cache writes.
- Source test counts are not test execution results.

## Previously verified exact SHA
Code SHA `80ac8c6b692ffb86cd040d474d733ea0f04c3e21`:
- GitHub Actions `tests` run `50122770622`: success — SQLite PHPUnit, receipt integrity, workflow regression, migration rollback/reapply, static quality, OpenAPI lint, frontend contracts/build and loyalty regression.
- GitHub Actions `operations-mysql` run `50122775992`: success — MySQL 8.4 migrations, full Laravel suite and rollback/reapply.
- GitHub Actions `security-audit` run `50122781112`: success.
- GitHub Actions `assistant-1-pwa-browser` run `50122786298`: success — 7/7 Chromium cases.
- GitHub Actions `assistant-1-pwa-formatter` run `50122721156`: success.
- These results apply only to SHA `80ac8c6`, not the current feature HEAD.

## Local/device limitations
- No local tests were run in this environment.
- WAMP `127.0.0.1:8000`, Android Chrome install, iOS/iPadOS Safari install and desktop installation/update are not yet owner-device verified.
