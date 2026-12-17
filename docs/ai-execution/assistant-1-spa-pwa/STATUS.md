# وضعیت اجرایی — Lenya SPA + PWA

**Status:** PWA FOUNDATION + INDEXEDDB DRAFTS IMPLEMENTED — BROWSER ACCEPTANCE ADDED  
**Branch:** `feature/lenya-spa-pwa-platform`  
**Previous verified head:** `358d3361396304e7d10beb96917480c56e45a37b`  
**Observed development/main:** `0339f608ea3055254128e7008210a1311838a14d`  

## Progress
| Area | State |
|---|---|
| Laravel/Inertia/React/Vite baseline | Verified |
| 132 page / 92 component inventory | Counted; docs need reconciliation |
| PWA manifest, icons, install/update UI | Implemented |
| Safe Service Worker/offline fallback | Implemented |
| IndexedDB scoped drafts | Implemented |
| Draft CRUD/count/TTL and scope tests | Static contracts added |
| Real Chromium Service Worker/IndexedDB acceptance | New workflow and tests added; run pending |
| SQLite backend suite | Passed on previous exact SHA |
| MySQL 8.4 full suite + migration rollback | Passed on previous exact SHA |
| Security audit | Passed on previous exact SHA |
| Frontend contract | 416/417 passed; remaining regex assertion corrected in this change |
| Frontend build | Skipped until contract suite is green |
| Actual low-risk form recovery UX | Not integrated |
| Business offline queue/sync | Not implemented by design |
| SPA/performance and route inventory | Pending |
| Android/iOS/Desktop/WAMP owner acceptance | Pending |

## Execution constraint
The container has no working direct Git clone path for GitHub. All branch edits are committed through the connected GitHub integration; tests run through GitHub Actions. Never mark tests successful until their run concludes for the exact SHA.

## NEXT_ACTION
Check formatter workflow, exact-head SQLite/MySQL/security CI and new Chromium PWA browser workflow. Repair any concrete failure before connecting drafts to a form.
