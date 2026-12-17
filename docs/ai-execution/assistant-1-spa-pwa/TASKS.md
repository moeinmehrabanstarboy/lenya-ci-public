# Task Register

Legend: [x] implemented/verified as stated, [~] in progress or code added but exact-head validation pending, [ ] not started, [!] owner-side verification.

## Git and governance
- [x] Inspect development/main refs and compare history.
- [x] Create `feature/lenya-spa-pwa-platform` from the mission base development SHA.
- [x] Keep commits on the dedicated feature branch only.
- [x] Re-read refs and checkpoint on resume; development/main remain read-only.
- [~] Reconcile feature divergence before integration: last comparison is 32 ahead / 5 behind development.
- [ ] Obtain explicit owner authorization before any merge, rebase, cherry-pick or transfer to development.

## Architecture / Inventory
- [x] Confirm Laravel 13 + Inertia 3 + React 19 + Vite Plus baseline.
- [x] Confirm SSR enabled and current Inertia entrypoint/layout behavior.
- [x] Identify auth/tenant/workspace shared props as private.
- [x] Count source files: 132 page modules and 92 component modules.
- [ ] Audit runtime routes, API and policy contracts.
- [ ] Update `docs/UI_PAGE_INVENTORY.md` and Apple HIG inventories.
- [ ] Audit Inertia navigation, history, scroll, preserve-state and partial/deferred props.
- [ ] Measure SPA navigation and page-load performance from a reproducible baseline.

## PWA foundation
- [x] Manifest and brand icons.
- [x] Safe, narrow Service Worker static cache.
- [x] Offline fallback page.
- [x] PWA registration and update lifecycle.
- [x] Install prompt and iOS/iPadOS instructions.
- [x] Real Chromium acceptance for offline fallback/cache allowlist on previously validated code.
- [x] Maximum 256 fingerprinted build-asset cache entries implemented.
- [x] Serialized cache pruning for concurrent asset requests implemented.
- [x] Invalid and legacy asset cache entries removed during pruning.
- [~] Cache cap, concurrency and legacy-entry browser cases added; exact-head CI pending.
- [ ] Android/iOS/Desktop installation acceptance.

## Offline and Sync
- [x] IndexedDB schema v1 with scope/user/expiry indexes.
- [x] Scoped local draft CRUD and expiration cleanup.
- [x] Per-scope cap of 50 drafts and 20,000-character body limit.
- [x] Browser-verified user/tenant/workspace isolation on previously validated code.
- [x] Browser-verified seven-day TTL and user purge on previously validated code.
- [x] Confirmed private APIs/Inertia/mutations are not replayed offline.
- [x] BroadcastChannel user purge across tabs implemented.
- [x] Two-tab browser acceptance case added; exact-head CI pending.
- [ ] Integrate draft storage into selected low-risk forms after reviewing form semantics and privacy.
- [ ] Browser-validate logout/account changes across actual application tabs.
- [ ] Tenant/workspace switch acceptance in actual application UI.
- [ ] Queue lifecycle/idempotency and sync handlers only after server contracts are reviewed.
- [x] No credentials, payment data, financial records or business mutations are queued.

## Validation / Handoff
- [x] SQLite regression suite passed on `80ac8c6`.
- [x] MySQL 8.4 regression suite passed on `80ac8c6`.
- [x] Security audit passed on `80ac8c6`.
- [x] Frontend lint/contracts/build passed on `80ac8c6`.
- [x] Chromium PWA browser suite 7/7 passed on `80ac8c6`.
- [~] Re-run all suites after cache/cross-tab additions on exact current code SHA.
- [ ] Runtime route and page/component inventory acceptance.
- [!] Android/iOS/Desktop installation acceptance.
- [!] WAMP local acceptance and safe test DB instructions.
- [ ] Final merge-readiness review; no merge without explicit permission.
