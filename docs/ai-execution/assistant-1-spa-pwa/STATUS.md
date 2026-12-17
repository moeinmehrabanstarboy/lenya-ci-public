# وضعیت اجرایی — Lenya SPA + PWA

**Status:** PWA FOUNDATION + BOUNDED CACHE + CROSS-TAB DRAFT CLEANUP — EXACT-HEAD VALIDATION REQUIRED  
**Branch:** `feature/lenya-spa-pwa-platform`  
**Last previously CI-verified application SHA:** `80ac8c6b692ffb86cd040d474d733ea0f04c3e21`  
**Last observed development/main:** `0339f608ea3055254128e7008210a1311838a14d`

## Completed implementation
| Area | State |
|---|---|
| Laravel 13 / Inertia 3 / React 19 / Vite Plus baseline | Verified |
| Initial source inventory | 132 page modules / 92 component modules |
| PWA manifest, icons, offline fallback | Implemented |
| Narrow Service Worker static cache | Implemented |
| Fingerprinted build-asset cache cap (256) and eviction | Implemented in current branch code |
| Concurrent cache-pruning serialization | Implemented in current branch code |
| Removal of invalid/legacy asset cache entries | Implemented in current branch code |
| Install/update/online status UI | Implemented |
| IndexedDB scoped draft CRUD | Implemented |
| Draft TTL/count/body bounds | Implemented |
| Previous-user draft cleanup | Implemented |
| BroadcastChannel cross-tab cleanup | Implemented in current branch code |
| Browser coverage for cache cap/concurrency/cleanup | Test cases added; exact-head run still required |
| Previous CI on SHA `80ac8c6` | Passed; see TEST-REPORT.md |

## Not yet accepted
| Area | State |
|---|---|
| Exact current-head CI after cache/cross-tab changes | Required |
| Runtime route/API/policy inventory | Pending |
| SPA navigation, history, state and performance audit | Pending |
| Actual low-risk form draft restore UX | Pending |
| Business offline sync | Deliberately disabled pending server contracts |
| Android/iOS/Desktop installation acceptance | Owner-device verification pending |
| WAMP local acceptance | Owner-device verification pending |
| Full page/component acceptance inventory | Pending |

## Git integration state
- Feature branch is **32 commits ahead and 5 commits behind** current `development` at last comparison.
- `development` and `main` were identical at SHA `0339f608ea3055254128e7008210a1311838a14d`.
- Merge base is `dde626971bcd499065f0e8e3212116a949aecd3e`.
- The feature branch must remain isolated while work and validation continue. No merge, rebase, cherry-pick or write to development/main is authorized by this continuation request.
- Before integration, review the five newer development commits and resolve divergence only after explicit owner authorization for the chosen integration operation.

## Security guardrails
- Cache only same-origin fingerprinted Vite assets and the data-free offline document.
- Authenticated HTML, Inertia responses, API/Sanctum, third-party requests and all non-GET traffic remain network-only.
- IndexedDB is not encrypted and is restricted to low-sensitivity plain-text drafts.
- No credentials, session tokens, payment data, financial records, reservations or privileged business mutations may be stored or queued.
- Server authorization remains authoritative; client-side scope is not an authorization boundary.

## NEXT_ACTION
1. Run exact-head formatter, frontend contracts, build, backend SQLite/MySQL, security and Chromium PWA workflows.
2. Review runtime route/API/policy inventory and update page/component inventories.
3. Audit Inertia navigation and shared props for performance and tenant/workspace state leakage.
4. Integrate safe draft restore only into a verified low-risk form.
5. Keep owner-device WAMP and mobile acceptance clearly marked as pending until actually run.
