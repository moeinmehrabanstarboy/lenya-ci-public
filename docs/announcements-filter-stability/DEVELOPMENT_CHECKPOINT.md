# Announcements inbox card stability checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Source branch: `feature/announcements-filter-card-stability` (preserved; historical audit/recovery only)
- Pull request: [#191](https://github.com/moeinmehrabanstarboy/lenya-ci-public/pull/191) — **merged**
- Merge commit: `cf3951db9e5191c0a7125f04fc69f492ff5fd886`
- Merged source head: `ccf93f45737af6b5ca8ce6303e400ca50534de3b`
- Development head at latest status refresh: `294616ca2422787793a5db7f6c5c3dd3b61f61bb`
- `main`: `0339f608ea3055254128e7008210a1311838a14d` (untouched)

## Delivered

- Stable announcement-card geometry when switching between all, unread and archived filters.
- Fixed action-column footprint between read and unread cards, with an accessible-hidden placeholder when mark-as-read is unavailable.
- Responsive minimum card height and reserved title, metadata, body and timestamp areas.
- Full titles and message bodies remain visible without line clamping or truncation.
- Inertia filter-request lifecycle exposed with `aria-busy`; view/category/search controls are disabled while a filter visit is active.
- Existing recipient scoping, filtering, pagination, per-item read/archive operations and translations are preserved.
- Added a focused frontend contract for stable card layout and filter-loading behavior.

## Files included in PR #191

- `resources/js/pages/announcements/index.tsx`
- `tests/Frontend/Announcements/contract.test.mjs`
- `AGENTS.md`
- `docs/coordination/branch-governance.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/announcements-filter-stability/DEVELOPMENT_CHECKPOINT.md`

## Post-merge validation status

- Security Audit on merge commit: runs `52807686676` and `52807679851` succeeded.
- Tests run `52807679915`: pending at refresh; no successful completion reported.
- Operations MySQL run `52807679951`: in progress at refresh.
- UX 131-page browser acceptance run `52807679861`: in progress at refresh.
- Development Frontend Format run `52807679903`: failed its concurrency guard after Oxfmt completed a 23-file formatting pass. Development advanced during the run, so it refused to push from the stale checkout. No formatting mismatch was reported; no formatter push was made.
- The earlier full SQLite suite on implementation commit `c46bc1abe4d8e99a288935f05b71feebbb37f4d9` encountered unrelated Financial/Operations and ChequeManagement test failures. Frontend contract/build steps were skipped because the full PHPUnit step failed first.
- Local TypeScript, production build and manual WAMP/browser acceptance were not executed. No full suite/build/browser pass is claimed.

## Final integration state

- PR #191 is merged into `development` at `cf3951db9e5191c0a7125f04fc69f492ff5fd886`; current `development` HEAD after documentation-only reconciliations is `294616ca2422787793a5db7f6c5c3dd3b61f61bb`.
- The source branch is retained, not deleted; it is no longer an active workstream.
- Follow-up implementation belongs on `development` unless the owner explicitly reassigns another branch.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`.

## Final CI refresh — 2026-12-30

- Security Audit on the merge commit succeeded (`52807686676`, `52807679851`).
- Tests (`52807679915`) remained pending; Operations MySQL (`52807679951`) and UX 131-page browser acceptance (`52807679861`) remained in progress at the latest status query. No full pass is claimed.
- Development Frontend Format (`52807679903`) completed Oxfmt and `fmt --check` over 23 files, then stopped at its stale-HEAD guard when development advanced during formatting. This was not a formatting mismatch; no formatter push was made.
- The current `development` commits after the merge affected only `AGENTS.md` and Checkpoint/governance documents; announcement source and contract test are unchanged.
- `main` remains untouched at `0339f608ea3055254128e7008210a1311838a14`.
