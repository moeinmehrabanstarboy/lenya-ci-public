# Task Register

Legend: [x] complete, [~] in progress, [ ] not started, [!] owner-side verification.

## Git and governance
- [x] Inspect development/main refs and compare history.
- [x] Create `feature/lenya-spa-pwa-platform` from exact development SHA.
- [x] Keep commits on the dedicated feature branch only.
- [x] Re-read refs and checkpoint on resume; development/main remain read-only.

## Architecture / Inventory
- [x] Confirm Laravel 13 + Inertia 3 + React 19 + Vite Plus baseline.
- [x] Confirm SSR enabled and current Inertia entrypoint/layout behavior.
- [x] Identify auth/tenant/workspace shared props as private.
- [x] Count source files: 132 page modules and 92 component modules.
- [ ] Audit runtime routes, API and policy contracts.
- [ ] Update `docs/UI_PAGE_INVENTORY.md` and Apple HIG inventories.

## PWA foundation
- [x] Manifest and brand icons.
- [x] Safe, narrow Service Worker static cache.
- [x] Offline fallback page.
- [x] PWA registration and update lifecycle.
- [x] Install prompt and iOS/iPadOS instructions.
- [x] Real Chromium acceptance for offline fallback/cache allowlist.

## Offline and Sync
- [x] IndexedDB schema v1 with scope/user/expiry indexes.
- [x] Scoped local draft CRUD and expiration cleanup.
- [x] Per-scope cap of 50 drafts and 20,000-character body limit.
- [x] Browser-verified user/tenant/workspace isolation.
- [x] Browser-verified seven-day TTL and user purge.
- [x] Confirmed private APIs/Inertia/mutations are not replayed offline.
- [ ] Add maximum Service Worker build-asset cache entries and eviction test.
- [ ] Add BroadcastChannel user purge across tabs and two-tab acceptance.
- [ ] Integrate draft storage into selected low-risk forms after product review.
- [ ] Browser-validate logout/account changes across tabs.
- [ ] Tenant/workspace switch acceptance in actual application UI.
- [ ] Queue lifecycle/idempotency and sync handlers only after server contracts are reviewed.
- [x] No credentials, payment data, financial records or business mutations are queued.

## Validation / Handoff
- [x] SQLite regression suite passed on `80ac8c6`.
- [x] MySQL 8.4 regression suite passed on `80ac8c6`.
- [x] Security audit passed on `80ac8c6`.
- [x] Frontend lint/contracts/build passed on `80ac8c6`.
- [x] Chromium PWA browser suite 7/7 passed on `80ac8c6`.
- [ ] Re-run all suites after next PWA cache/cross-tab update.
- [ ] Android/iOS/Desktop installation acceptance.
- [ ] WAMP local acceptance and safe test DB instructions.
