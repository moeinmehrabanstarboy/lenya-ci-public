# Task Register

Legend: [x] complete, [~] in progress, [ ] not started, [!] blocked / owner-side verification.

## Git and governance
- [x] Inspect development/main HEADs and compare history.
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
- [x] Safe, versioned Service Worker.
- [x] Offline fallback page.
- [x] PWA registration and update lifecycle.
- [x] Install prompt and iOS/iPadOS instructions.

## Offline and Sync
- [x] IndexedDB schema v1 with scope/user/expiry indexes.
- [x] Scoped local draft CRUD and expiration cleanup.
- [x] Per-scope cap of 50 drafts and 20,000-character body limit.
- [x] Account-transition cleanup for the observed prior user.
- [x] No credentials, payment data, financial records or business mutations are queued.
- [ ] Integrate draft storage into selected low-risk forms after product ownership review.
- [ ] Validate account logout and identity cleanup across multiple tabs.
- [ ] Tenant/workspace switch browser acceptance.
- [ ] Queue lifecycle/idempotency and sync handlers only after server contracts are reviewed.

## Validation / Handoff
- [x] SQLite and MySQL regression suites passed on preceding exact commit.
- [x] Security audit passed on preceding exact commit.
- [ ] Corrected frontend contract suite on latest exact SHA.
- [ ] Frontend build on latest exact SHA.
- [ ] New Chromium PWA/IndexedDB browser workflow.
- [ ] Android/iOS/Desktop installation acceptance.
- [ ] Windows/WAMP handoff and safe test DB instructions.
