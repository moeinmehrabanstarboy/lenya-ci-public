# وضعیت اجرایی — Lenya SPA + PWA

**Status:** PWA FOUNDATION + MIME-SAFE BOUNDED CACHE + CROSS-TAB DRAFT CLEANUP — PWA BROWSER GREEN, FULL CI PENDING  
**Branch:** `feature/lenya-spa-pwa-platform`  
**Latest feature HEAD:** `46bb24348d2507c50ec46195ff7c45f6aec02159`  
**Latest functional code SHA:** `19a655ee1d42b4b1a1794102c4937a7eab7c3109` (the subsequent commit is formatter-only)  
**Last observed development/main:** `0339f608ea3055254128e7008210a1311838a14d`

## Completed implementation
| Area | State |
|---|---|
| Laravel 13 / Inertia 3 / React 19 / Vite Plus baseline | Verified |
| Initial source inventory | 132 page modules / 92 component modules |
| Runtime Laravel route inventory | 592 routes; zero unresolved controller targets |
| PWA manifest, icons, offline fallback | Implemented |
| Narrow Service Worker static cache | Implemented |
| Fingerprinted build-asset cache cap (256) and eviction | Implemented |
| Serialized cache pruning for concurrent requests | Implemented |
| Invalid/legacy asset cleanup | Implemented |
| MIME validation before cache writes and cache hits | Implemented |
| Stale HTML cache-hit eviction before serving asset | Implemented |
| Install/update/online status UI | Implemented |
| IndexedDB scoped draft CRUD | Implemented |
| Draft TTL/count/body bounds | Implemented |
| Previous-user draft cleanup + BroadcastChannel cross-tab propagation | Implemented |
| Chromium PWA acceptance | 13/13 passed on functional code SHA `19a655e` |
| Formatter | Success; formatter-only commit `46bb243` |

## Not yet accepted
| Area | State |
|---|---|
| Exact latest-head full CI | Pending/in progress |
| Runtime route/API/policy authorization audit | Partial; route registry generated, policy review pending |
| SPA navigation, history, state and performance audit | Pending |
| Actual low-risk form draft restore UX | Pending |
| Business offline sync | Deliberately disabled pending server contracts |
| Android/iOS/Desktop installation acceptance | Owner-device verification pending |
| WAMP local acceptance | Owner-device verification pending |
| Full page/component acceptance inventory | Pending |

## Git integration state
- Feature branch is **52 commits ahead and 5 commits behind** current `development` at last comparison.
- `development` and `main` were identical at SHA `0339f608ea3055254128e7008210a1311838a14d`.
- Merge base is `dde626971bcd499065f0e8e3212116a949aecd3e`.
- Feature branch remains isolated. No write, merge, rebase or cherry-pick was made to development or main.
- Review the five newer development commits and the complete feature diff before integration; obtain explicit owner authorization before any history-changing integration operation.

## Security guardrails
- Cache only same-origin fingerprinted Vite assets with extension-matched MIME types and the data-free offline document.
- Authenticated HTML, Inertia responses, API/Sanctum, third-party requests and all non-GET traffic remain network-only.
- IndexedDB is not encrypted and is restricted to low-sensitivity plain-text drafts.
- No credentials, session tokens, payment data, financial records, reservations or privileged business mutations may be stored or queued.
- Server authorization remains authoritative; client-side scope is not an authorization boundary.

## NEXT_ACTION
1. Finish latest-head browser and full tests workflows; record exact results.
2. Complete MySQL validation and re-run only if code changes require it.
3. Review runtime route/API/policy contracts and map routes to UI pages.
4. Audit Inertia navigation and shared props for performance and tenant/workspace state leakage.
5. Keep owner-device WAMP and mobile acceptance pending until actually run.
