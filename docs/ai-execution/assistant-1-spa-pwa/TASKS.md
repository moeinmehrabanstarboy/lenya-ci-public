# Task Register

Legend: [x] complete, [~] in progress, [ ] not started, [!] blocked / owner-side verification.

## Git and governance
- [x] Inspect development/main HEADs and compare history.
- [x] Create `feature/lenya-spa-pwa-platform` from exact development SHA.
- [x] Verify no branch with this exact name existed.
- [ ] Keep all task commits on this branch only.
- [ ] Re-read remote refs and checkpoint on every resume.

## Architecture / Inventory
- [x] Confirm Laravel 13 + Inertia 3 + React 19 + Vite Plus baseline.
- [x] Confirm SSR enabled and current Inertia entrypoint/layout behavior.
- [x] Identify auth/tenant/workspace shared props as private.
- [x] Count source files: 132 page modules and 92 component modules.
- [ ] Audit runtime routes, API and policy contracts.
- [ ] Update `docs/UI_PAGE_INVENTORY.md` and Apple HIG inventories.

## PWA foundation
- [ ] Manifest and brand icons.
- [ ] Safe, versioned Service Worker.
- [ ] Offline fallback page.
- [ ] PWA registration and update lifecycle.
- [ ] Install prompt and iOS/iPadOS instructions.

## Offline and Sync
- [ ] IndexedDB schema, scope keys and migrations.
- [ ] Local drafts/notes and expiration cleanup.
- [ ] Queue lifecycle and idempotency model.
- [ ] Explicit server sync handlers and conflict contract.
- [ ] online/manual retry paths.
- [ ] Logout and account/tenant/workspace cleanup.

## Validation / Handoff
- [ ] Frontend lint/typecheck/build and frontend contract tests.
- [ ] PHPUnit/Feature/Authorization/Tenant isolation tests.
- [ ] Browser PWA and offline tests.
- [ ] Android/iOS/Desktop acceptance.
- [ ] Windows/WAMP handoff and safe test DB instructions.
