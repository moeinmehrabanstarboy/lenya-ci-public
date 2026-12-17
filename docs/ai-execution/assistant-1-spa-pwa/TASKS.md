# Task Register

Legend: [x] implemented/verified as stated, [~] in progress or code added but exact-head validation pending, [ ] not started, [!] owner-side verification.

## Git and governance
- [x] Inspect development/main refs and compare history.
- [x] Create `feature/lenya-spa-pwa-platform` from the mission base development SHA.
- [x] Keep commits on the dedicated feature branch only.
- [x] Re-read refs and checkpoint on resume; development/main remain read-only.
- [~] Reconcile feature divergence before integration: last comparison is 64 ahead / 5 behind development.
- [ ] Obtain explicit owner authorization before any merge, rebase, cherry-pick or transfer to development.
- [x] Add source-backed merge-readiness review and document the current blockers (`MERGE-READINESS.md`).
- [ ] Simulate target reconciliation and resolve checkpoint overlap only after explicit authorization.

## Architecture / Inventory
- [x] Confirm Laravel 13 + Inertia 3 + React 19 + Vite Plus baseline.
- [x] Confirm SSR enabled and current Inertia entrypoint/layout behavior.
- [x] Identify auth/tenant/workspace shared props as private.
- [x] Count source files: 132 page modules and 93 component modules.
- [x] Generate runtime route inventory: 592 routes, zero unresolved controller targets.
- [x] Add `RUNTIME-ROUTE-INVENTORY.md` summary and preserve CI JSON artifact.
- [x] Initial source-level audit of `HandleInertiaRequests::share()` and global navigation consumers.
- [~] First-pass source-backed tenancy consumer matrix created (TENANCY-CONSUMER-MATRIX.md); full scan of all 225 React page/component modules remains open.
- [ ] Measure dashboard/workspace query count, database time and serialized prop size.
- [~] Initial Public API token/scope/tenant-boundary review documented (PUBLIC-API-AUTHORIZATION-REVIEW.md); all controller object-level authorization and 592-route browser authorization audit remain open.
- [x] Reconcile static inventories against the complete tree: 132 page modules / 93 component modules; full acceptance remains 0/132 pages and 0/93 components.
- [~] Added full shared-tenancy contract, partial-reload and post-tenant-switch stale-workspace feature tests; CI execution pending. Back/forward, scroll, preserve-state, deferred props and tenant-switch partial-reload acceptance remain open.
- [ ] Measure SPA navigation and page-load performance from a reproducible baseline.

## PWA foundation
- [x] Manifest and brand icons.
- [x] Safe, narrow Service Worker static cache.
- [x] Offline fallback page.
- [x] PWA registration and update lifecycle.
- [x] Install prompt and iOS/iPadOS instructions.
- [x] Maximum 256 fingerprinted build-asset cache entries implemented.
- [x] Serialized cache pruning for concurrent asset requests implemented.
- [x] Invalid and legacy asset cache entries removed during pruning.
- [x] Extension-matched MIME validation before network cache writes.
- [x] MIME validation on cache hits; stale HTML fallback entries are evicted before serving.
- [x] Chromium PWA browser suite 13/13 passed on code SHA `46bb243`.
- [ ] Android/iOS/Desktop installation acceptance.

## Offline and Sync
- [x] IndexedDB schema v1 with scope/user/expiry indexes.
- [x] Scoped local draft CRUD and expiration cleanup.
- [x] Per-scope cap of 50 drafts and 20,000-character body limit.
- [x] Browser-verified user/tenant/workspace isolation on previously validated code.
- [x] Browser-verified seven-day TTL and user purge on previously validated code.
- [x] Confirmed private APIs/Inertia/mutations are not replayed offline.
- [x] BroadcastChannel user purge across tabs implemented.
- [x] Two-tab browser acceptance case passed in 13-case suite.
- [ ] Integrate draft storage into selected low-risk forms after reviewing form semantics and privacy.
- [ ] Browser-validate logout/account changes across actual application tabs.
- [ ] Tenant/workspace switch acceptance in actual application UI.
- [ ] Queue lifecycle/idempotency and sync handlers only after server contracts are reviewed.
- [x] No credentials, payment data, financial records or business mutations are queued.

## Validation / Handoff
- [x] Full SQLite regression suite and migration rollback/reapply passed on `46bb243` (run `50131864904`).
- [x] Full MySQL 8.4 Laravel suite and migration rollback/reapply passed on `19a655e` (run `50131523184`).
- [x] Security audit passed on `46bb243`.
- [x] Formatter passed; formatter-only commit `46bb243`.
- [x] Chromium PWA browser suite 13/13 passed on `19a655e`.
- [x] Full `tests` workflow on `46bb243` completed successfully (run `50131864904`).
- [x] MySQL 8.4 full Laravel suite and migration rollback/reapply passed on `19a655e` (run `50131523184`); PHP/backend source unchanged through `46bb243`.
- [ ] Runtime API/policy and page/component inventory acceptance.
- [!] Android/iOS/Desktop installation acceptance.
- [x] WAMP isolated worktree + test DB handoff and validation commands documented.
- [!] WAMP local acceptance and safe test DB execution by owner.
- [x] Initial merge-readiness review documented; branch is explicitly **not yet merge-ready**.
- [ ] Complete remaining audits and target reconciliation; no merge without explicit permission.
