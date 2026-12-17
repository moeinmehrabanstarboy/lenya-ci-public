# Test Report

## Current verified code SHA
`80ac8c6b692ffb86cd040d474d733ea0f04c3e21`

| Workflow | Run | Result | Coverage |
|---|---:|---|---|
| tests | 50122770622 | success | SQLite PHPUnit, receipt integrity, workflow regression, migration rollback/reapply, static quality, OpenAPI lint, frontend contracts, frontend build, SQLite loyalty regression |
| operations-mysql | 50122775992 | success | MySQL 8.4 migrations, full Laravel suite, migration rollback/reapply |
| security-audit | 50122781112 | success | Dependency/security audit |
| assistant-1-pwa-browser | 50122786298 | success | Chromium PWA/Service Worker/IndexedDB acceptance, 7 tests passed |
| assistant-1-pwa-formatter | 50122721156 | success | Pinned Vite Plus/Oxfmt formatting |

## Browser acceptance details (7/7)
1. Persian RTL installable manifest and PNG icons.
2. Fingerprinted static asset caching; private HTML, API and Inertia responses are not cached.
3. Data-free offline navigation fallback and cached static asset access.
4. API/Inertia/mutation requests are neither queued nor replayed while offline.
5. IndexedDB draft CRUD isolates user/tenant/workspace scopes.
6. Per-scope draft count cap and seven-day expiry.
7. Purging one user's drafts leaves another user's records intact.

## Historical failures resolved
- Earlier static-quality failures were corrected and pinned formatter workflow now succeeds.
- One whitespace-sensitive PWA registration regex failure was corrected.
- Browser harness helpers were moved into browser scope; current Chromium workflow is green.
- Do not interpret these earlier run failures as current test status.

## Local/device limitations
- No local tests were run in this environment.
- WAMP `127.0.0.1:8000`, Android Chrome install, iOS/iPadOS Safari install and desktop installation/update are not yet owner-device verified.
