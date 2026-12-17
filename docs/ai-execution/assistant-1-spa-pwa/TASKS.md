# Task Register

Legend: [x] complete, [~] in progress, [ ] not started, [!] blocked / owner-side verification.

## Git and governance
- [x] Inspect development/main HEADs and compare history.
- [x] Create `feature/lenya-spa-pwa-platform` from exact development SHA.
- [x] Verify no branch with this exact name existed.
- [x] Keep all task commits on the dedicated feature branch only.
- [x] Re-read remote refs and checkpoint on resume; no changes to development/main.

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
- [x] Logout/account-change cleanup based on the observed Inertia identity.
- [ ] Integrate draft storage into selected low-risk forms after product ownership review.
- [ ] Queue lifecycle and idempotency model (design only until safe server contracts exist).
- [ ] Explicit server sync handlers and conflict contract.
- [ ] online/manual retry paths for individually approved operations.
- [ ] Tenant/workspace switch acceptance in browser.
- [x] No credentials, payment data, financial records or business mutations are queued.

## Validation / Handoff
- [ ] Frontend lint/typecheck/build and frontend contract tests on the exact latest SHA.
- [ ] PHPUnit/Feature/Authorization/Tenant isolation tests.
- [ ] Browser PWA and offline tests.
- [ ] Android/iOS/Desktop acceptance.
- [ ] Windows/WAMP handoff and safe test DB instructions.
