# Test Report — Lenya SPA + PWA

## Tested application code
`46bb24348d2507c50ec46195ff7c45f6aec02159`

Current feature branch documentation ref before this report update: `dc2d0dedd4490428ad6a2c66055b993e0bee827b`. Commits through that ref after code SHA 46bb are documentation/checkpoint-only.

## GitHub Actions results
| Workflow | Run | Tested code SHA | Result |
|---|---:|---|---|
| `tests` | 50131864904 | 46bb243 | Success |
| `assistant-1-pwa-browser` | 50131875240 | 46bb243 | Success — 13 passed, 0 failed |
| `security-audit` | 50131869477 | 46bb243 | Success |
| `operations-mysql` | 50131523184 | 19a655e | Success |
| `assistant-1-pwa-formatter` | 50131523295 | 19a655e | Success; generated formatter-only code commit 46bb243 |

### Full SQLite / frontend / build run — 50131864904
The quality job completed successfully, including:
- Full SQLite PHPUnit suite.
- SQLite purchase receipt integrity tests.
- SQLite workflow regression tests.
- Migration rollback and reapply.
- Frontend dependency installation and Wayfinder TypeScript generation.
- Static quality checks.
- OpenAPI contract lint.
- Frontend contract tests.
- Production frontend build.
- SQLite loyalty regression tests.

Runtime route inventory export and artifact upload also succeeded in this run.

### Chromium PWA acceptance — 50131875240
**13 passed, 0 failed.** The Playwright Chromium suite covers manifest/icons, private response exclusion, offline fallback, no offline mutation replay, IndexedDB user/tenant/workspace isolation, TTL/count/body bounds, cross-tab cleanup, bounded/concurrent cache pruning, legacy entry cleanup, MIME validation and stale HTML cache-hit eviction.

### MySQL 8.4 — 50131523184
The full Laravel suite against MySQL 8.4 passed. Database initialization, application install, migrations, complete test suite, and migration rollback/reapply all completed successfully on code SHA `19a655e`. PHP/backend source did not change between `19a655e` and `46bb243`; the latter contains only a formatter change to a frontend contract test.

### Security and formatting
- Dependency security audit run `50131869477` passed on SHA `46bb243`.
- Formatter run `50131523295` passed on SHA `19a655e`; its only output was formatting in the frontend PWA contract test, producing `46bb243`.

### Runtime route inventory
- Laravel runtime `route:list --json`: 592 routes.
- Unresolved Controller/Action targets: 0.
- CI artifact: `assistant-1-runtime-route-inventory-46bb24348d2507c50ec46195ff7c45f6aec02159`, artifact ID `17152263241`.
- This checks route target resolution only. It does not prove policy, role, tenant, workspace or business-level authorization correctness; those audits remain open.

## Not run / owner-side verification
- No local WAMP acceptance was run in this environment.
- Android Chrome, iOS/iPadOS Safari and Desktop installation/update were not tested on the owner's physical devices.
- MySQL tests used the isolated GitHub Actions service DB, not the owner's local or production DB.


## New unvalidated tests — 2026-12-17

- Added test_dashboard_exposes_the_complete_navigation_tenancy_contract.
- Added test_dashboard_partial_reload_can_request_the_shared_tenancy_contract.
- Source commit: dfbff2169449bdeb9429b495ebab9dd3920c64ba; spacing-only follow-up: de84cfc324c306ca45663d569b4a180e0ea61a3e.
- GitHub Actions reports no workflow run for the new head at the time of this report. These tests are pending; no local PHPUnit run was available in this environment.

- Extended TenantSwitchTest to assert that the next dashboard Inertia response uses the target tenant/workspace and does not include the previous tenant's workspace. Commit: 7ff37aae847606c510af47c4f1df206472ecdc88. This new test also awaits execution; GitHub reports no checks/runs for the new head.

- Added post-tenant-switch stale-workspace Inertia assertion in TenantSwitchTest (commit 7ff37aae847606c510af47c4f1df206472ecdc88). This is also pending execution.
- Latest test-code head: 7ff37aae; GitHub reports no combined status and no workflow runs. No new test is counted as passing.
- Local WAMP handoff now includes focused backend, frontend contract, production build, full backend and PWA browser commands; these are instructions only, not executed results.

## Exact-head run started — 2026-12-17

Source commit: `1e7e3b0aa371e1c05e48484c3bbbfb849c9a807c`.

- Tests workflow: run `50137959639`; quality job in progress. Full SQLite PHPUnit, migration rollback/reapply, frontend contracts and production build are pending.
- MySQL 8.4: run `50137959605`; queued.
- Security audit: run `50137959606`; queued.
- New test: every legacy tax-registry compatibility route must retain `auth` middleware.
- Existing PWA Chromium result remains 13/13 on unchanged code SHA `46bb243` (run `50131875240`). This does not replace the exact-head backend tests.
- No exact-head workflow result is yet marked pass/fail. Do not merge while runs are pending or PR mergeability is false.

## Current exact source/test head — 2026-12-17

Source/test commit: `f741cb3ee27872e6f8d8145750782c5661f06814`.

- Tests workflow `50138156797`: pending/queued; jobs not yet returned by the Actions API.
- MySQL 8.4 workflow `50138156777`: queued.
- Security audit workflow `50138157179`: queued.
- New route test assertions require authentication on every legacy tax-registry compatibility route and throttling on every mutation route.
- Existing PWA browser result remains 13 passed / 0 failed on unchanged PWA code SHA `46bb243`, run `50131875240`.
- No exact source/test-head workflow is currently reported successful or failed. Await completion before decision.
