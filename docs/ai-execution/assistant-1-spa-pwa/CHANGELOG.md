# Changelog

## 2026-12-17 — Mission bootstrap
- Created dedicated branch `feature/lenya-spa-pwa-platform` from development SHA `dde626971bcd499065f0e8e3212116a949aecd3e`.
- Completed first-pass Git, stack, Inertia, middleware, inventory and PWA baseline inspection.
- Confirmed the documented 131/86 inventory is stale relative to the current source tree (132 pages/92 components).

## 2026-12-17 — PWA foundation
- Added Persian/RTL standalone manifest, PNG icons, safe offline fallback and Service Worker.
- Added production registration, browser install/update notices and Apple mobile Add to Home Screen guidance.
- Service Worker does not cache private HTML, Inertia responses, API responses or non-GET operations.

## 2026-12-17 — IndexedDB scoped draft foundation
- Added versioned IndexedDB persistence for short plain-text drafts.
- Enforced user/tenant/workspace scope keys, per-scope record caps, draft expiration and content-size bounds.
- Added user/scope/expiry cleanup helpers and best-effort logout/account-transition cleanup.
- No business operation is queued or replayed; sensitive records and credentials remain excluded.

## 2026-12-17 — Earlier exact-head acceptance
- Formatter workflow `50122721156` succeeded.
- Full SQLite test workflow `50122770622` passed, including frontend lint/contracts/build and loyalty regression.
- MySQL 8.4 workflow `50122775992` passed full Laravel suite and migration rollback/reapply.
- Security audit `50122781112` passed.
- Chromium PWA browser workflow `50122786298` passed all 7 tests.
- Verified application code SHA: `80ac8c6b692ffb86cd040d474d733ea0f04c3e21`.

## 2026-12-17 — Bounded cache, cross-tab cleanup and MIME safety
- Implemented 256-entry maximum for fingerprinted Vite assets with serialized pruning and invalid/legacy entry removal.
- Added BroadcastChannel propagation for previous-user draft cleanup across open tabs.
- Added MIME-type validation so a successful HTML fallback cannot be stored under a JavaScript/CSS/image/font asset URL.
- Added browser acceptance for HTML fallback exclusion and frontend contract coverage for the MIME guard.
- Current feature HEAD: `e824345a993198ce8fdf17843b9d2d1529cf774d`.
- Exact-head CI runs are queued/pending; results will be recorded only after completion.

## Next
- Poll current-head CI and fix any failures.
- Continue runtime route inventory and Inertia SPA performance audit.
- Complete WAMP and owner-device acceptance.
