# Docs loading experience — development checkpoint

- Date: 2026-12-30
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Work branch: `feature/docs-nonblocking-loading`
- Base: `development` at `b45f201d5e6fccb89501002454bf9d4166d5cb06`
- `main` observed at `0339f608ea3055254128e7008210a1311838a14d`; not modified.
- Scope: non-blocking loading feedback for `/docs` article navigation; restrained page-entry motion; request-scoped reuse of article metadata/Markdown; reduce unused article data in show-page responses; focused frontend/backend/browser contracts.
- Starting inspection: Docs Inertia global progress is disabled; Docs layout has no route lifecycle feedback. `DocsCatalog` recomputes the published article list from Markdown on multiple calls in one controller request; `DocsController::show` sends the full `articles` list (including `searchText`) although `docs/show` does not consume it.
- No application code changed yet. Registry/branch authorization is being recorded first.
- Tests: not run yet.
- Next: implement catalog caching and compact show props, add delayed Docs-only Inertia navigation status/entry motion, focused regression tests, update root checkpoint, inspect exact-head Actions.
- Governance: no PR, merge, rebase, cherry-pick or synchronization authorized. Keep `development` and `main` unchanged.
