# Checkpoint — Lenya SPA + PWA

## Snapshot
- Mission date: 2026-12-17.
- Dedicated branch: `feature/lenya-spa-pwa-platform`.
- Base branch/SHA: `development` @ `dde626971bcd499065f0e8e3212116a949aecd3e`.
- Latest observed `development` and `main`: `0339f608ea3055254128e7008210a1311838a14d` (same SHA at last resume check).
- Parent of this corrective commit: `c33a70417b985ff891f3de9be0e749ba2636df4a`.
- Feature branch intentionally remains based on the earlier development snapshot and diverges from newer development/main. No merge or rebase is performed without explicit authorization. No commit/ref was written to development or main.

## Delivered
- PWA manifest fa-IR/RTL, 192x192 and 512x512 PNG icons, safe offline fallback.
- Service Worker caches only allowlisted fingerprinted Vite build assets and static offline/manifest resources; private HTML, Inertia, API, auth and non-GET traffic remain network-only.
- React registration, online status, install prompt, iOS Add to Home Screen guide and update lifecycle.
- IndexedDB draft schema v1; composite scope isolation by user/tenant/workspace; per-scope 50-record cap, seven-day TTL, 120-character title and 20,000-character plain-text body caps.
- Local draft save/list/get/delete and purge by user/scope/expiry.
- PWA root observes current Inertia user identity and purges previous-user records after logout/account transition. Cleanup is best-effort if sessionStorage/IndexedDB is unavailable.
- Static frontend contracts cover manifest, icons, SW allowlist, IndexedDB indexes/scope/TTL/caps and identity cleanup.
- Playwright browser acceptance suite added for Chromium Service Worker, offline fallback, static cache allowlist, private response exclusion, non-queued mutations, IndexedDB CRUD, scope isolation, TTL, count bounds and per-user purge. Harness self-containment fixes included in this commit.

## CI — exact commit history
- On `730ab8946bad9e52fe338ee1a3bb8072bf782468`: SQLite suite, receipt integrity, workflow regressions, migration rollback/reapply and security audit passed; static quality failed on one unused alias and five node:test promise warnings; frontend contracts/build were skipped.
- On `dad62ed0c7e91719776908d281c574167de7c084`: SQLite PHPUnit and related regressions passed; static quality passed but changed-file formatting failed on three PWA files; frontend contracts/build skipped. MySQL 8.4 and security passed.
- Formatter workflow `50120337585` successfully formatted the PWA files and pushed `358d3361396304e7d10beb96917480c56e45a37b`.
- On exact SHA `358d3361396304e7d10beb96917480c56e45a37b`: SQLite PHPUnit, receipt integrity, workflow regression, migration rollback/reapply, static quality, OpenAPI lint and security audit passed. Frontend contracts reported 416/417 passing; the only failure was a regex assertion that did not allow the formatted line break between `navigator.serviceWorker` and `.register`. Build was skipped due to that contract failure.
- Exact MySQL run `50120395509` passed MySQL 8.4 migrations, the full Laravel suite and migration rollback/reapply.
- On `bbab9c2da0bbb752b6dca3f864fc2d1218cb72f1`, formatter, SQLite/MySQL/security and Chromium browser workflows were triggered; browser harness had two Node-only helper references which are corrected in this commit. Exact final outcomes must be read from GitHub Actions.
- No local tests were run in this execution environment; GitHub Actions is the validation source.

## Files changed to date
- `public/manifest.webmanifest`, `public/sw.js`, `public/offline.html`, `public/pwa-192.png`, `public/pwa-512.png`.
- `resources/js/pwa/register.ts`, `resources/js/pwa/drafts.ts`, `resources/js/components/pwa/pwa-status.tsx`, `resources/js/app.tsx`, `resources/views/app.blade.php`.
- `tests/Frontend/PWA/pwa-contract.test.mjs`, `tests/Browser/PWA/pwa.browser.test.mjs`, `package.json`.
- Dedicated workflows: `.github/workflows/assistant-1-pwa-formatter.yml`, `.github/workflows/assistant-1-pwa-browser.yml`.
- Mission docs under `docs/ai-execution/assistant-1-spa-pwa/`.

## Remaining / known limitations
- IndexedDB is persistence, not encrypted storage. Only low-sensitivity plain-text drafts are allowed; never store credentials, session tokens, payment information, financial records or sensitive business payloads.
- Session identity cleanup is best-effort and must be browser-validated. IndexedDB scope is an application isolation mechanism, not a substitute for server authorization.
- No actual business form currently uses the draft store; integrate only selected low-risk forms after product ownership review.
- No business write queue/sync is implemented. Booking/payment/stock/finance/admin mutations stay online.
- Runtime route inventory, SPA performance measurement, Android/iOS/Desktop installation checks and WAMP owner-side acceptance remain open.

## Next action
1. Confirm corrected frontend contract, static quality and build on the latest exact SHA.
2. Run the new Chromium PWA browser workflow and repair any real Service Worker/IndexedDB behavior it finds.
3. Validate logout/account change and tenant/workspace isolation in browser.
4. Only then integrate draft recovery UX into selected low-risk forms; keep main/development untouched.
