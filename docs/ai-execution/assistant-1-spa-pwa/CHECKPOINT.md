# Checkpoint — Lenya SPA + PWA

## Current snapshot
- Mission date: 2026-12-17.
- Dedicated branch: `feature/lenya-spa-pwa-platform`.
- Current feature HEAD after the latest code/test commit: `e824345a993198ce8fdf17843b9d2d1529cf774d`.
- Latest code changes in this continuation: `cdec0c69bd7265b7583ff10bc8f6b0cf4c06e24b` (Service Worker MIME validation), `c1e7db961594798ef12331dcec79f2ce56db3fa6` (browser test), `e824345a993198ce8fdf17843b9d2d1529cf774d` (frontend contract test).
- Last previously fully CI-verified application SHA: `80ac8c6b692ffb86cd040d474d733ea0f04c3e21`. Do not extend its pass result to the newer code.
- Mission base: `development` @ `dde626971bcd499065f0e8e3212116a949aecd3e`.
- Last observed `development` and `main`: both `0339f608ea3055254128e7008210a1311838a14d`.
- Last comparison: feature is 38 commits ahead / 5 behind development; merge base remains `dde626971bcd499065f0e8e3212116a949aecd3e`.
- No write, merge, rebase or cherry-pick was made to development or main.

## Delivered
- PWA manifest in Persian/RTL with standalone display, dashboard start URL and 192x192/512x512 PNG icons.
- Data-free offline fallback page.
- Service Worker with a narrow static cache allowlist:
  - Pre-caches only `/offline.html` and `/manifest.webmanifest`.
  - Caches only same-origin fingerprinted Vite files under `/build/assets/`.
  - Leaves authenticated HTML, Inertia responses, API/Sanctum, third-party requests and all non-GET traffic network-only.
  - Does not queue or replay business mutations.
  - Limits fingerprinted build-asset cache to 256 entries and serializes pruning.
  - Removes invalid/legacy asset paths during pruning.
  - Newly validates response MIME type against the asset extension before Cache Storage writes, preventing a successful HTML fallback from being cached as JavaScript/CSS/image/font.
- React PWA registration, online/offline indicator, install prompt, iOS/iPadOS Add to Home Screen guidance and service-worker update UI.
- Versioned IndexedDB draft schema v1 with strict composite user/tenant/workspace scope.
- Draft save/list/get/delete and purge operations; 7-day TTL, 50-record per-scope cap, 120-character title cap and 20,000-character body cap.
- PWA root observes Inertia user identity and performs best-effort previous-user draft cleanup; BroadcastChannel propagates cleanup across tabs.
- Frontend contract coverage for MIME validation.
- Chromium browser coverage for bounded/concurrent cache pruning, legacy-entry cleanup and rejection of HTML fallback content from the static asset cache.
- Dedicated formatter and Chromium acceptance workflows.

## Exact-head CI state — feature HEAD `e824345a993198ce8fdf17843b9d2d1529cf774d`
The following GitHub Actions runs were observed queued/pending at checkpoint time; no result is claimed yet:
- `assistant-1-pwa-browser` run `50130561598` — queued.
- `assistant-1-pwa-formatter` run `50130561605` — queued.
- `tests` run `50130561679` — pending.
- `security-audit` run `50130561927` — queued.
- `operations-mysql` run `50130561942` — pending.
- Browser test source now contains 12 Playwright cases; frontend PWA contract source contains 12 contract cases. These counts describe source tests, not passing test results.
- Previous exact-head CI on SHA `80ac8c6` passed (SQLite, MySQL 8.4, security, frontend, build and 7/7 Chromium). See TEST-REPORT.md; those results do not validate the latest MIME guard.

## Files changed in this continuation
- `public/sw.js`
- `tests/Browser/PWA/pwa.browser.test.mjs`
- `tests/Frontend/PWA/pwa-contract.test.mjs`
- `docs/ai-execution/assistant-1-spa-pwa/STATUS.md`
- `docs/ai-execution/assistant-1-spa-pwa/TASKS.md`
- `docs/ai-execution/assistant-1-spa-pwa/ROADMAP.md`
- This checkpoint, test report and changelog are being reconciled with the latest code state.

## Remaining / known limitations
- IndexedDB is persistent browser storage, not encrypted storage. It is restricted to low-sensitivity plain-text drafts; never store credentials, session tokens, financial/payment data, reservations or sensitive business payloads.
- IndexedDB scope is a client-side isolation mechanism only; server authorization remains authoritative.
- No business mutation queue/sync exists by design. Booking/payment/stock/finance/admin mutations stay online until server idempotency, authorization revalidation and conflict contracts are explicitly proven.
- Draft storage is not yet attached to actual user forms; integrate only after identifying a safe low-risk form and confirming its semantics.
- SPA performance measurement, runtime route:list/API/policy inventory and update/navigation stress tests remain open.
- Android Chrome, iOS/iPadOS Safari and desktop install/update acceptance remain owner-device checks.
- WAMP owner-side run at `http://127.0.0.1:8000` remains outstanding; no destructive database actions allowed.
- Feature/development divergence is unresolved. Review the five newer development commits and the complete diff before any integration. The current request is continuation only, not permission to merge/rebase/cherry-pick.

## Next action after Resume
1. Re-read branch refs and this checkpoint; compare development/main again.
2. Poll all five exact-head workflows above and record actual results.
3. Fix any failures and rerun affected workflows on the resulting exact SHA.
4. Continue runtime route/API/policy inventory and Inertia SPA navigation/performance audit.
5. Integrate safe draft restore only into a verified low-risk form.
6. Keep all work on this feature branch; do not merge to development or main without separate explicit authorization.
