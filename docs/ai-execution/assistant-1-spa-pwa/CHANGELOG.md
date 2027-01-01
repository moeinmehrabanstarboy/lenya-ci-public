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

## 2026-12-17 — Cache privacy hardening
- Added a 256-entry maximum for fingerprinted Vite assets with serialized pruning and invalid/legacy entry removal.
- Added BroadcastChannel propagation for previous-user draft cleanup across open tabs.
- Added extension-matched MIME validation before cache writes and cache hits.
- Stale HTML cache entries are deleted and fetched again from the network rather than served as JavaScript/CSS.
- Added browser coverage for HTML fallback exclusion, stale cache eviction, and frontend MIME contract checks.
- Corrected escaped regex literals detected by the formatter.
- Chromium browser acceptance passed 13/13 on SHA `19a655e`.
- Security audit passed on formatter-only HEAD `46bb243`; full application tests remain queued and MySQL is running.

## Next
- Finish exact-head full tests and MySQL validation.
- Continue runtime route/API/policy inventory and Inertia SPA performance audit.
- Complete WAMP and owner-device acceptance.


## 2026-12-17 — Runtime route audit, Inventory reconciliation and CI acceptance
- Exported resolved Laravel runtime route inventory in CI: 592 registered routes, zero unresolved Controller/Action targets.
- Restored the legacy tax registration route target with a compatibility adapter; preserved eight route names and added route-action coverage.
- Reconciled static React inventory against the complete mission-branch tree: 132 pages and 93 components. Added the previously omitted hospitality reservation-create page and seven components; acceptance remains 0/132 pages and 0/93 components.
- Chromium PWA acceptance: 13/13 on code SHA `46bb243`.
- SQLite suite, frontend contracts, static checks and production build passed on `46bb243`; security audit passed on the same SHA.
- Full MySQL 8.4 Laravel suite and migration rollback/reapply passed on `19a655e`; PHP/backend sources were unchanged through `46bb243`.
- Added a safer WAMP handoff based on a detached worktree and an isolated test database.
- Remaining: policy/tenant authorization audit, Inertia consumer/performance mapping, navigation acceptance and owner-device checks.
