# Changelog

## 2026-12-17 — Mission bootstrap
- Created dedicated branch `feature/lenya-spa-pwa-platform` from development SHA `dde626971bcd499065f0e8e3212116a949aecd3e`.
- Completed first-pass Git, stack, Inertia, middleware, inventory and PWA baseline inspection.
- Confirmed the documented 131/86 inventory is stale relative to the current source tree (132 pages/92 components).
- No application source files changed in this bootstrap entry.

## 2026-12-17 — PWA foundation
- Added Persian/RTL standalone manifest, PNG icons, safe offline fallback and Service Worker.
- Added production registration, browser install/update notices and Apple mobile Add to Home Screen guidance.
- Service Worker does not cache private HTML, Inertia responses, API responses or non-GET operations.
- Initial CI identified six static-quality warnings; fixed in the follow-up commit and queued for exact-head revalidation.
