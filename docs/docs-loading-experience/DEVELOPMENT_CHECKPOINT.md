# Docs loading experience — development checkpoint

- Date: 2026-12-30
- Repository: moeinmehrabanstarboy/lenya-ci-public
- Work branch: feature/docs-nonblocking-loading
- Base: development at b45f201d5e6fccb89501002454bf9d4166d5cb06
- Implementation commit: 9b79b994810b7d5899a10441de09ab21088a22eb
- main observed at 0339f608ea3055254128e7008210a1311838a14d; not modified.

## Implemented

- Docs-only Inertia GET navigation indicator with 160 ms threshold, accessible polite status, non-blocking interaction, completion cleanup and exclusion of feedback POST requests.
- RTL-aware animated progress strip and restrained page-entry motion with reduced-motion fallback.
- Hover prefetch on Docs article links.
- Request-scoped caches for published definitions, article summaries and Markdown file contents.
- Separate lightweight article summaries from full-text search data; category and article navigation no longer require Markdown-to-HTML conversion for every guide.
- Removed unused full article list and search/body text fields from article detail responses while preserving search data on the Docs index.
- Added backend/frontend regression coverage and a delayed browser navigation test; Docs browser workflow enabled on this branch.

## Validation snapshot

- Docs browser workflow 52793668770: dependencies installed; browser dependency setup was in progress at the last observation. Focused backend/frontend and browser tests had not started.
- Repository Tests workflow 52793668773: in progress. Security Audit 52793668928: queued.
- No tests, build, type check or browser acceptance are recorded as passed yet.
- Manual WAMP/browser acceptance remains outstanding.

## Files in implementation slice

- .github/workflows/lenya-docs-browser.yml
- app/Http/Controllers/DocsController.php
- app/Services/Docs/DocsCatalog.php
- package.json
- resources/css/lenya-docs.css
- resources/js/layouts/docs-layout.tsx
- resources/js/components/docs-sidebar.tsx
- resources/js/pages/docs/index.tsx
- resources/js/pages/docs/show.tsx
- tests/Feature/Docs/DocsPublicAccessTest.php
- tests/Frontend/Docs/docs-loading-experience.test.mjs
- tests/Browser/Docs/docs.browser.test.mjs

## Next

1. Poll exact-head workflows and inspect failing job logs.
2. Fix evidence-backed Docs regressions only; run focused PHP/frontend/browser checks.
3. Record final results and commit hashes here and in the root checkpoint.
4. Request owner decision before a PR or integration into development.

No PR, merge, rebase, cherry-pick or synchronization is authorized. Keep development and main untouched.
