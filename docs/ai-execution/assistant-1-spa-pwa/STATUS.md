# وضعیت اجرایی — Lenya SPA + PWA

**Status:** PWA FOUNDATION + SCOPED DRAFT STORE IMPLEMENTED — EXACT-HEAD CI REQUIRED  
**Branch:** `feature/lenya-spa-pwa-platform`  
**Base SHA:** `dde626971bcd499065f0e8e3212116a949aecd3e`  
**Last verified branch HEAD before current commit:** `a981fe939111c66a3e25d473b4affcb27244b0e6`  
**Observed development:** `4e4d2d7674c03cbb9bd32792a6ec425c8022ae6d`  
**Observed main:** `1e5ca76d96fc9560a16201c2b561f6b1aaee6737`

## Progress
| Area | State |
|---|---|
| Git refs / checkpoint resume | Verified |
| Laravel/Inertia/React/Vite baseline | Verified |
| 132 page / 92 component inventory | Counted; docs need reconciliation |
| PWA manifest and icons | Implemented |
| Safe Service Worker/offline fallback | Implemented; automated acceptance pending |
| Install/update UI | Initial implementation |
| IndexedDB scoped drafts | Implemented; exact-head CI pending |
| Logout/account cleanup | Best-effort identity transition cleanup |
| Actual form draft recovery UX | Not integrated |
| Business offline queue/sync | Not implemented by design |
| SPA/performance audit | Pending |
| Browser/mobile/WAMP acceptance | Pending |

## CI history
- `730ab8946bad9e52fe338ee1a3bb8072bf782468`: SQLite suite/integrity/workflow/migration tests passed; static quality failed on six warnings; security passed; old MySQL execution cancelled.
- `a981fe939111c66a3e25d473b4affcb27244b0e6`: security run `50118253114` passed; tests run `50118253097` was still running when last polled. Re-check the exact run.
- No local test claim is made.

## Execution constraint
The container has no working direct Git clone path for GitHub. All branch edits are committed through the connected GitHub integration; tests run through GitHub Actions. Never mark tests successful until their run concludes for the exact SHA.

## NEXT_ACTION
Check CI for the latest IndexedDB commit, repair issues if found, then browser-verify scope/logout/expiry. Draft storage must remain opt-in for low-sensitivity content only.
