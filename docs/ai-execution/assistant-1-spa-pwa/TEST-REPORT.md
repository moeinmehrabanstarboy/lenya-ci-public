# Test Report

## PWA foundation commit `730ab8946bad9e52fe338ee1a3bb8072bf782468`
- SQLite PHPUnit suite: success.
- Purchase receipt integrity: success.
- Workflow regression: success.
- SQLite migration rollback/reapply: success.
- Security audit: success.
- Static quality: failure due six warnings (unused type alias + five node:test promise warnings); fixed in the next commit.
- Frontend contract tests/build: skipped because static quality exited nonzero.
- MySQL run `50117452436`: cancelled after the next branch commit; not a pass.

## PWA static-quality correction `a981fe939111c66a3e25d473b4affcb27244b0e6`
- Removed the unused alias and explicitly marked node:test registrations as intentional.
- Added PNG signature and dimension contract assertions.
- Security audit run `50118253114`: success.
- Tests run `50118253097`: in progress at last poll. Exact completion status must be checked.

## Scoped IndexedDB draft-store commit
- Static contracts expanded to verify versioned IndexedDB stores, composite user/tenant/workspace scope, expiry and size/count bounds, and account-transition cleanup.
- Awaiting CI on the exact commit after push.
- Local/browser tests not executed in this environment.

## Not yet tested
- Real IndexedDB CRUD and quota behavior in target browsers.
- Logout/account-switch cleanup across multiple tabs.
- Tenant/workspace boundary acceptance.
- PWA installation, offline navigation and update activation on Android, iOS/iPadOS, Chrome and Edge.
- Actual low-risk form draft persistence and restore.
