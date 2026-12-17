# وضعیت اجرایی — Lenya SPA + PWA

**Status:** PWA FOUNDATION + MIME-SAFE BOUNDED CACHE + CROSS-TAB DRAFT CLEANUP — VALIDATION RUNNING  
**Branch:** `feature/lenya-spa-pwa-platform`  
**Latest code SHA:** `19a655ee1d42b4b1a1794102c4937a7eab7c3109`  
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
| Browser cases for cache limits, concurrency, MIME and stale cache | 13 cases in current source; current run pending/in progress |

## Not yet accepted
| Area | State |
|---|---|
| Exact current-head CI | Running; see TEST-REPORT.md |
| Runtime route/API/policy authorization audit | Partial; route registry generated, policy review pending |
| SPA navigation, history, state and performance audit | Pending |
| Actual low-risk form draft restore UX | Pending |
| Business offline sync | Deliberately disabled pending server contracts |
| Android/iOS/Desktop installation acceptance | Owner-device verification pending |
| WAMP local acceptance | Owner-device verification pending |
| Full page/component acceptance inventory | Pending |

## Git integration state
- Feature branch is **45 commits ahead and 5 commits behind** current `development` at last comparison.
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
1. Finish current exact-head formatter, browser, SQLite/frontend/build, MySQL and security workflows.
2. Review runtime route/API/policy contracts and map routes to UI pages.
3. Audit Inertia navigation and shared props for performance and tenant/workspace state leakage.
4. Integrate safe draft restore only into a verified low-risk form.
5. Keep owner-device WAMP and mobile acceptance pending until actually run.
