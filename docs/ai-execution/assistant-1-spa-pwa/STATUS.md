# وضعیت اجرایی — Lenya SPA + PWA

**Status:** PWA BROWSER ACCEPTANCE GREEN; FULL CI + SPA PERFORMANCE MEASUREMENT IN PROGRESS  
**Branch:** `feature/lenya-spa-pwa-platform`  
**Latest feature HEAD:** `ab81a2195e5cf6c57070e9506694ba4361e51a5b`  
**Latest code/test commit:** `46bb24348d2507c50ec46195ff7c45f6aec02159` (formatter-only after functional PWA code `19a655e`)  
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
| Chromium PWA acceptance | 13/13 passed on functional SHA `19a655e` |
| Security audit | Success on formatter-only HEAD `46bb243` |
| Inertia shared-props source audit | Initial findings recorded in `SPA-PERFORMANCE-AUDIT.md` |

## Not yet accepted
| Area | State |
|---|---|
| Exact latest-head full CI | Browser in progress; tests in progress; see TEST-REPORT.md |
| MySQL 8.4 exact-head validation | Running on functional SHA `19a655e`; backend source unchanged after it |
| Runtime route/API/policy authorization audit | Partial; route registry generated, policy review pending |
| SPA navigation, history, state and performance measurements | Pending |
| Actual low-risk form draft restore UX | Pending |
| Business offline sync | Deliberately disabled pending server contracts |
| Android/iOS/Desktop installation acceptance | Owner-device verification pending |
| WAMP local acceptance | Owner-device verification pending |
| Full page/component acceptance inventory | Pending |

## Git integration state
- Feature branch is **58 commits ahead and 5 commits behind** current `development` at last comparison.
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
1. Finish exact-head browser and full tests workflows; record exact results.
2. Finish MySQL validation; rerun if relevant backend code changes.
3. Map every `tenancy.*` consumer and measure query count, duration and payload size before optimizing shared props.
4. Continue Inertia navigation, history, partial/deferred props and tenant/workspace state audit.
5. Keep owner-device WAMP and mobile acceptance pending until actually run.
