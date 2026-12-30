# Docs loading experience — development checkpoint

- Date: 2026-12-30
- Repository: moeinmehrabanstarboy/lenya-ci-public
- Work branch: feature/docs-nonblocking-loading
- Original base: development at b45f201d5e6fccb89501002454bf9d4166d5cb06
- Implementation commit: 9b79b994810b7d5899a10441de09ab21088a22eb
- Latest feature commit before development sync: fd843d0374d5808d085c996682f1c06d7430a0ca
- Synchronized with latest development HEAD 8d1926e4032d54fe68547ce5e6aa6b07a80e73ed using a two-parent merge commit on this feature branch; no rebase/cherry-pick used.
- main last observed at 0339f608ea3055254128e7008210a1311838a14d; not modified.

## Implemented

- Docs-only Inertia GET navigation indicator with a 160 ms threshold, accessible polite status, non-blocking interaction, completion cleanup and exclusion of feedback POST requests.
- RTL-aware animated progress strip and restrained page-entry motion with reduced-motion fallback.
- Hover prefetch on Docs article links.
- Request-scoped caches for published definitions, article summaries and Markdown file contents.
- Separate lightweight article summaries from full-text search data; category and article navigation use compact summaries.
- Removed unused full article list and search/body text fields from article detail responses while preserving search data on the Docs index.
- Added backend/frontend regression coverage and delayed browser navigation test.
- Preserved current development `package.json` changes, including media-upload contracts, and registered the Docs loading contract alongside them.
- Preserved latest development root checkpoint content, including the Growth Agent and Media upload integration history.

## Validation snapshot

- Earlier exact-head Docs browser run 52794005666 was cancelled when the implementation checkpoint commit advanced the branch; focused tests did not start.
- Earlier exact-head Security Audit run 52794005629 succeeded on fd843d0374d5808d085c996682f1c06d7430a0ca.
- Exact-head validation must be rerun on the synchronized merge commit; no Docs browser/backend/frontend test pass is claimed yet.
- Manual WAMP/browser acceptance remains outstanding.

## Next

1. Run exact-head Docs backend/frontend/browser and repository/security CI on the synchronized branch.
2. Open/verify the PR into development, inspect mergeability and exact-head check conclusions, then merge only after passing checks.
3. Record the actual merge SHA and post-merge CI in this and the root checkpoint.

No merge into development or main is performed by this synchronization commit. No PR is created until exact-head validation is complete.

## Docs non-blocking loading experience — CI contract fix — 2026-12-30

- Synchronized integration candidate commit: 67b8c4724a9606bda8f5f7ed91d5554e922cfc75 (two-parent merge of the source branch and latest development).
- Exact-head Docs CI run 52794005666 exposed a regression in `DocsCatalog::articles()`: the existing public catalog contract and tests expect each article summary to retain its `related` slug list.
- Restored `related` metadata to the full article-index records while keeping it out of the lightweight article detail payload. This preserves the pre-existing index contract and does not expand the new article-detail response.
- All other 11 Docs Feature tests, including the new one-read request-cache regression test, passed in that run; one existing metadata test failed because of the missing key. Frontend and browser steps were skipped after the backend failure.
- Security Audit succeeded on pre-sync exact head fd843d0374d5808d085c996682f1c06d7430a0ca. The synchronized head requires fresh exact-head validation.
- Next: run focused Docs backend/frontend/browser checks against the fix commit before opening/merging the PR.

## Docs browser workflow concurrency correction — 2026-12-30

- PR #187 initially started the Docs browser workflow while the same feature-branch push workflow was still active.
- Both events used the same concurrency group (`lenya-docs-browser-feature/docs-nonblocking-loading`), so GitHub cancelled the PR browser run before setup completed.
- Added the event kind to the concurrency group so push and pull_request validations cannot cancel each other. Multiple runs of the same PR still share the PR-number group.
- No application behavior changed. Exact-head Docs browser QA must be rerun after this workflow correction.


## PHP style correction — 2026-12-30

- Exact-head aggregate CI found `class_attributes_separation` in `tests/Feature/Docs/DocsPublicAccessTest.php`, due to one redundant blank line between test methods.
- Removed that blank line in commit `121ad735c92b6b7a134310b4caab86d06a25b518`.
- No application/runtime behavior changed. Focused Docs browser QA and Security Audit passed on the predecessor; the formatter and full relevant checks must be rerun on this exact commit.
- Aggregate non-Docs checks also showed existing formatting findings in Payments files. Those files are out of scope and unchanged.
- Next: verify exact-head focused Docs backend/frontend/browser, formatter, repository tests, MySQL and security checks; merge PR #187 into `development` only after relevant checks pass. `main` remains untouched.


## Integrated into development — 2026-12-30

- PR: #187 — Improve non-blocking loading experience for public Docs.
- Source branch: `feature/docs-nonblocking-loading`; final head: `e08ef5b16576e141e9fd5a084f95122127fe69d0` (branch preserved for audit/recovery).
- Target: `development`; pre-merge base: `8d1926e4032d54fe68547ce5e6aa6b07a80e73ed`.
- Merge commit: `68abf6b44039b71b506da94ab500e07fc2071fe4` (normal two-parent merge; parent 1 was the pre-merge development HEAD and parent 2 was the feature HEAD).
- Exact feature-head test results: `DocsPublicAccessTest.php` — 12 passed / 319 assertions; Docs frontend contracts — 9 passed; Docs browser responsive/accessibility suite — 7 passed; Pint — all 3 changed Docs PHP files passed.
- Focused Docs browser workflow run `52795979623`: success. Dependency vulnerability audit `52795979681`: success. Security job in validation run `52795979602`: success.
- Repository-wide checks surfaced unrelated baseline problems outside this PR: malformed regular expressions in Dashboard and Financial frontend contract files, and formatting issues in Payment files. No unrelated files were modified to silence those findings.
- Full SQLite and MySQL suites were still running at the integration point; post-merge development tests are pending/in progress and must be checked independently. No full-suite pass is claimed here.
- `main` remains unchanged at `0339f608ea3055254128e7008210a1311838a14d`.

## Resume / next action

- Verify post-merge development test, MySQL and security workflow results for merge commit `68abf6b44039b71b506da94ab500e07fc2071fe4` (and any later checkpoint-only commit).
- Keep all follow-up Docs fixes within the Docs workstream; leave existing Dashboard, Financial and Payments baseline findings with their owners unless the project owner assigns them.
- Do not merge or alter any other branch as part of this work.
