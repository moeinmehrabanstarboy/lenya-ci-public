# Checkpoint — Lenya SPA + PWA

## Snapshot
- Mission date: 2026-12-17.
- Dedicated branch: `feature/lenya-spa-pwa-platform`.
- Base branch/SHA: `development` @ `dde626971bcd499065f0e8e3212116a949aecd3e`.
- Observed `development`: `4e4d2d7674c03cbb9bd32792a6ec425c8022ae6d`.
- Observed `main`: `1e5ca76d96fc9560a16201c2b561f6b1aaee6737`.
- Last verified feature branch HEAD before this checkpoint commit: `a981fe939111c66a3e25d473b4affcb27244b0e6`.
- Branch is intentionally not rebased onto the newer development head yet. No commit/ref was written to development or main.

## Delivered
- PWA manifest fa-IR/RTL, 192x192 and 512x512 PNG icons, safe offline fallback.
- Service Worker caches only allowlisted fingerprinted Vite build assets and static offline/manifest resources; private HTML, Inertia, API, auth and non-GET traffic remain network-only.
- React registration, online status, install prompt, iOS Add to Home Screen guide and update lifecycle.
- IndexedDB draft schema v1; composite scope isolation by user/tenant/workspace; per-scope 50-record cap, seven-day TTL, 120-character title and 20,000-character plain-text body caps.
- Local draft save/list/get/delete and purge by user/scope/expiry.
- PWA root observes current Inertia user identity and purges previous-user records after logout/account transition. Cleanup is best-effort if sessionStorage/IndexedDB is unavailable.
- Static frontend contracts cover manifest, icons, SW allowlist, IndexedDB indexes/scope/TTL/caps and identity cleanup.

## CI — exact commit history
- On `730ab8946bad9e52fe338ee1a3bb8072bf782468`: SQLite suite, receipt integrity, workflow regressions, migration rollback/reapply and security audit passed; static quality failed on one unused alias and five node:test promise warnings; frontend contracts/build were skipped. MySQL run `50117452436` was subsequently cancelled by the newer branch push; it is not a pass.
- Corrective commit `a981fe939111c66a3e25d473b4affcb27244b0e6`: removed the unused alias, marked node:test registrations intentionally ignored, and added PNG signature/dimension checks. Security audit `50118253114` passed. Tests run `50118253097` was in progress at last poll; exact final result must be checked before declaring green.
- No local tests were run in this execution environment; the remote CI is the available evidence. Browser/device installation/offline acceptance is still outstanding.

## Files changed to date
- `public/manifest.webmanifest`, `public/sw.js`, `public/offline.html`, `public/pwa-192.png`, `public/pwa-512.png`.
- `resources/js/pwa/register.ts`, `resources/js/components/pwa/pwa-status.tsx`, `resources/js/app.tsx`, `resources/views/app.blade.php`.
- `tests/Frontend/PWA/pwa-contract.test.mjs`, `package.json`.
- Mission docs under `docs/ai-execution/assistant-1-spa-pwa/`.

## Remaining / known limitations
- IndexedDB is a persistence layer, not encrypted storage. Only low-sensitivity draft text is allowed; do not put credentials, payment information, financial records or sensitive business payloads in it.
- Session identity cleanup is best-effort and must be validated in browser. IndexedDB scope is an application isolation mechanism, not a substitute for server authorization.
- No actual form currently uses the draft store; integrate only selected low-risk forms after review.
- No business write queue/sync is implemented. Booking/payment/stock/finance/admin mutations stay online.
- Runtime route inventory, SPA performance measurement, browser PWA QA and WAMP owner-side acceptance remain open.

## Next action
1. Read exact latest branch head and CI before further edits.
2. Resolve any CI static/type/build/contract issue for the IndexedDB commit.
3. Validate logout/account change and tenant/workspace isolation in browser.
4. Only then integrate draft recovery UX into selected low-risk forms; keep main/development untouched.
