# وضعیت اجرایی — Lenya SPA + PWA

**Status:** PWA FOUNDATION + INDEXEDDB DRAFTS — CURRENT CI GREEN  
**Branch:** `feature/lenya-spa-pwa-platform`  
**Last verified code SHA:** `80ac8c6b692ffb86cd040d474d733ea0f04c3e21`  
**Documentation checkpoint parent:** same code SHA; docs-only update follows.  
**Observed development/main:** `0339f608ea3055254128e7008210a1311838a14d`

## Completed
| Area | State |
|---|---|
| Laravel 13 / Inertia 3 / React 19 / Vite Plus baseline | Verified |
| Initial inventory | 132 page modules / 92 component modules |
| PWA manifest, icons, offline fallback | Implemented |
| Narrow Service Worker static cache | Implemented |
| Install/update/online status UI | Implemented |
| IndexedDB scoped draft CRUD | Implemented |
| Draft TTL/count/body bounds | Implemented |
| SQLite + related test suite | Passed on SHA `80ac8c6` |
| MySQL 8.4 full Laravel suite + migrations | Passed on SHA `80ac8c6` |
| Frontend lint/contracts/OpenAPI/build | Passed on SHA `80ac8c6` |
| Security audit | Passed on SHA `80ac8c6` |
| Chromium PWA acceptance | 7/7 passed on SHA `80ac8c6` |

## Pending
| Area | State |
|---|---|
| Explicit Service Worker cache size cap | Next implementation |
| Cross-tab logout/account cleanup | Next implementation |
| Draft restore UX in actual low-risk forms | Not integrated |
| Business offline sync | Deliberately disabled pending server contracts |
| Runtime route/API/policy inventory | Pending |
| SPA navigation and performance measurements | Pending |
| Android/iOS/Desktop install testing | Owner-device acceptance pending |
| WAMP local acceptance | Owner-device acceptance pending |

## Execution constraints
- Local tests were not run in this tool environment; the pass results above are from GitHub Actions.
- Feature commits only; development and main remain read-only.
- No merge, rebase or cherry-pick without explicit authorization.
- Never store credentials/session tokens or queue high-impact business mutations offline.

## NEXT_ACTION
Bound the Service Worker build-asset cache and propagate previous-user draft cleanup across tabs. Add browser acceptance tests and rerun all CI.
