# Checkpoint — Lenya SPA + PWA

## Current snapshot
- Mission date: 2026-12-17.
- Dedicated branch: `feature/lenya-spa-pwa-platform`.
- Last verified application/code SHA: `80ac8c6b692ffb86cd040d474d733ea0f04c3e21`.
- This checkpoint is a documentation-only follow-up commit with parent `80ac8c6b692ffb86cd040d474d733ea0f04c3e21`; no app code changed after the passing code SHA.
- Mission base: `development` @ `dde626971bcd499065f0e8e3212116a949aecd3e`.
- Last observed `development`: `0339f608ea3055254128e7008210a1311838a14d`.
- Last observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- The feature branch remains based on the earlier development snapshot and intentionally diverges from later development/main. Do not merge, rebase or cherry-pick without a separate explicit owner instruction. No ref or commit was written to development or main.

## Delivered
- PWA manifest in Persian/RTL with standalone display, dashboard start URL and 192x192/512x512 PNG icons.
- Data-free offline fallback page.
- Service Worker with a narrow static cache allowlist:
  - Pre-caches only `/offline.html` and `/manifest.webmanifest`.
  - Caches only same-origin fingerprinted Vite files under `/build/assets/`.
  - Leaves authenticated HTML, Inertia responses, API/Sanctum, third-party requests and all non-GET traffic network-only.
  - Does not queue or replay business mutations.
- React PWA registration, online/offline indicator, install prompt, iOS/iPadOS Add to Home Screen guidance and service-worker update UI.
- Versioned IndexedDB draft schema v1 with strict composite user/tenant/workspace scope.
- Draft save/list/get/delete and purge operations; 7-day TTL, 50-record per-scope cap, 120-character title cap and 20,000-character body cap.
- PWA root observes Inertia user identity and performs best-effort previous-user draft cleanup on account/logout transition.
- Static frontend contract tests and Playwright Chromium browser acceptance tests.
- Dedicated formatter and Chromium acceptance workflows.

## Exact-head CI — application SHA `80ac8c6b692ffb86cd040d474d733ea0f04c3e21`
All current checks listed below completed successfully on this exact code SHA:
- GitHub Actions `tests` run `50122770622`: success.
  - Full SQLite PHPUnit suite: success.
  - Purchase receipt integrity: success.
  - Workflow regression tests: success.
  - SQLite migration rollback/reapply: success.
  - Static quality checks: success.
  - OpenAPI lint: success.
  - Frontend contract suite: success.
  - Frontend build: success.
  - SQLite loyalty regression suite: success.
- GitHub Actions `operations-mysql` run `50122775992`: success.
  - MySQL 8.4 migrations: success.
  - Complete Laravel suite against MySQL 8.4: success.
  - MySQL migration rollback/reapply: success.
- GitHub Actions `security-audit` run `50122781112`: success.
- GitHub Actions `assistant-1-pwa-browser` run `50122786298`: success; **7/7 Playwright Chromium tests passed, zero failed/skipped**.
  - Persian RTL manifest and icons.
  - Static-only cache; private HTML/API/Inertia cache exclusion.
  - Offline fallback and cached static assets.
  - No offline API/Inertia/mutation replay.
  - IndexedDB scoped CRUD and cross-scope isolation.
  - Draft count/TTL limits.
  - Per-user purge without deleting another user's data.
- Formatter workflow `50122721156`: success.
- Earlier failing CI runs are historical and fixed; do not treat them as current failures.
- No local WAMP/device tests were performed in this execution environment. CI evidence above is remote GitHub Actions, not local validation.

## Files changed to date
- PWA/public: `public/manifest.webmanifest`, `public/sw.js`, `public/offline.html`, `public/pwa-192.png`, `public/pwa-512.png`.
- React/Laravel: `resources/js/pwa/register.ts`, `resources/js/pwa/drafts.ts`, `resources/js/components/pwa/pwa-status.tsx`, `resources/js/app.tsx`, `resources/views/app.blade.php`.
- Tests: `tests/Frontend/PWA/pwa-contract.test.mjs`, `tests/Browser/PWA/pwa.browser.test.mjs`.
- Package: `package.json` (PWA browser test script).
- Workflows: `.github/workflows/assistant-1-pwa-formatter.yml`, `.github/workflows/assistant-1-pwa-browser.yml`.
- Mission docs: `docs/ai-execution/assistant-1-spa-pwa/`.

## Remaining / known limitations
- IndexedDB is persistent browser storage, not encrypted storage. It is restricted to low-sensitivity plain-text drafts; never store credentials, session tokens, financial/payment data, reservations or sensitive business payloads.
- IndexedDB scope is a client-side isolation mechanism only; server authorization remains authoritative.
- Logout cleanup currently observes identity transitions in the current app instance. Multi-tab BroadcastChannel propagation and browser logout acceptance remain open.
- No business mutation queue/sync exists by design. Booking/payment/stock/finance/admin mutations stay online until server idempotency, authorization revalidation and conflict contracts are explicitly proven.
- Draft storage is not yet attached to actual user forms; integrate only after identifying a safe low-risk form and confirming its semantics.
- Service Worker build-asset cache currently has no explicit maximum-entry cap; add bounded pruning and test it before wider deployment.
- SPA performance measurement, runtime route:list/API/policy inventory and update/navigation stress tests remain open.
- Android Chrome, iOS/iPadOS Safari and desktop install/update acceptance remain owner-device checks.
- WAMP owner-side run at `http://127.0.0.1:8000` remains outstanding; no destructive database actions allowed.

## Next action after Resume
1. Read exact latest refs for this branch, development and main; check whether any newer commit exists.
2. Start with Service Worker bounded asset-cache pruning plus a real-browser eviction test.
3. Add cross-tab user-draft purge notification and a two-page Chromium acceptance test.
4. Re-run formatter, exact-head SQLite/frontend/build, MySQL, security and PWA browser CI.
5. Continue runtime route inventory and Inertia SPA navigation/performance audit.
6. Keep all work on this feature branch; do not merge to development or main without explicit permission.
