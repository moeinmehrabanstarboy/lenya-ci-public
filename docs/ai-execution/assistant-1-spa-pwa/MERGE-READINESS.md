# Merge Readiness Review — Lenya SPA + PWA

**Review date:** 2026-12-17  
**Dedicated branch:** `feature/lenya-spa-pwa-platform`  
**Feature HEAD:** `dc2d0dedd4490428ad6a2c66055b993e0bee827b`  
**Target:** `development`  
**Current target HEAD:** `0339f608ea3055254128e7008210a1311838a14d`

## Decision

**Not yet merge-ready.** The PWA implementation and its automated validation are in good shape, but the wider SPA mission is incomplete and the feature branch has not yet been reconciled with the latest target branch. This document is a review record, not authorization to merge, rebase, cherry-pick or update another branch.

## Git topology

- Compare: feature is **64 commits ahead / 5 commits behind** `development`.
- Merge base: `dde626971bcd499065f0e8e3212116a949aecd3e`.
- `development` and `main` currently both resolve to `0339f608ea3055254128e7008210a1311838a14d`.
- The five target-side commits are `fba0c5c`, `4e4d2d7`, `8cc39cf`, `0937328`, and `0339f60`.
- Aggregate comparison from the merge base reports target-side changes in `docs/DEVELOPMENT_CHECKPOINT.md` and `docs/product/platform-missions-and-rewards.md`. The merge promotion commit also records three frontend contract test files in its merge diff.
- The feature branch independently modifies `docs/DEVELOPMENT_CHECKPOINT.md`; this shared append-only checkpoint is a likely conflict hotspot and must be checked with a real merge simulation before integration. No conflict is claimed without that simulation.
- The feature does not contain the new product specification file in its changed-file list; preserve the development version when eventually reconciling.
- No PR was opened and no branch was modified during this review.

## Validation evidence

Application/test code SHA: `46bb24348d2507c50ec46195ff7c45f6aec02159`.

| Check | GitHub Actions run | Tested SHA | Result |
|---|---:|---|---|
| Full SQLite + frontend contracts + OpenAPI + production build | `50131864904` | `46bb243` | Success |
| Chromium PWA acceptance | `50131875240` | `46bb243` | 13 passed, 0 failed |
| Security audit | `50131869477` | `46bb243` | Success |
| MySQL 8.4 full Laravel suite + migration rollback/reapply | `50131523184` | `19a655e` | Success |
| Formatter | `50131523295` | `19a655e` | Success |

The only application/test change from `19a655e` to `46bb243` was formatter-only. Commits after `46bb243` through feature HEAD `dc2d0de` are documentation/inventory updates according to the branch comparison. The exact feature HEAD has not received a new full test run because those later commits are documentation-only; rerun the full suite after any application-code change or branch reconciliation.

## Scope review

### PWA implementation reviewed
- Persian/RTL standalone manifest and icons.
- Offline fallback contains no account data.
- Service Worker caches only the offline document, manifest and same-origin fingerprinted Vite assets with extension-matched MIME validation and bounded pruning.
- Inertia/private HTML, API/Sanctum, third-party traffic and non-GET mutations are not cached or replayed.
- IndexedDB draft storage is user/tenant/workspace scoped and bounded. It is not encrypted and must remain limited to low-sensitivity drafts.
- No financial, reservation, payment, credential or other business mutation queue exists. This restriction is intentional until server idempotency, authorization revalidation and conflict contracts are proven.

### Additional code in the branch diff
`app/Http/Controllers/Workspaces/WorkspaceTaxRegistrationController.php` is outside the SPA/PWA scope. Its eight compatibility routes delegate to current tax workflow controllers and the added feature test checks route-name/method/controller resolution. That test does not itself prove tenant authorization, policy behavior or end-to-end tax workflow correctness. Review this unrelated change separately before merge; do not silently broaden the SPA mission.

## Remaining blockers

1. **Branch reconciliation:** review the five target-side commits and resolve the shared checkpoint overlap. This requires explicit owner authorization before merge/rebase/cherry-pick or other history integration.
2. **Inertia contract audit:** map all consumers of `tenancy.*`; only the global navigation and workspace switcher have been confirmed so far. Do not defer the complete shared tenancy object.
3. **Performance baseline:** query count, database duration, serialized payload size, LCP/INP/CLS and SPA navigation timings have not been measured. No numeric improvement claim is supported.
4. **Authorization review:** map the 592 runtime routes to middleware, policies, API scopes and tenant/workspace checks. The zero unresolved controller targets result is not an authorization audit.
5. **SPA acceptance:** back/forward, preserve-state/scroll, partial/deferred props and tenant/workspace-switch stale-state tests remain open.
6. **Inventory acceptance:** 132 page modules and 93 component modules are catalogued; full page/component acceptance remains 0/132 and 0/93.
7. **Owner environment:** WAMP with an isolated test database and physical Android/iOS/Desktop installation/update checks remain unperformed.

## Safe next steps

- Continue read-only comparison and source-backed audits on this feature branch.
- Complete the route/authorization and tenancy consumer matrices without changing shared contracts prematurely.
- Add reproducible performance and Inertia navigation tests.
- Audit the tax compatibility adapter as a separate scope item.
- Once the owner authorizes history reconciliation, integrate only into the feature branch from the latest `development`, resolve conflicts, rerun all checks on the resulting exact SHA, then prepare a reviewable PR.
- Keep `development` and `main` untouched until separate explicit merge authorization.

## Reconciliation update — 2026-12-17

- Owner has explicitly authorized merge of this branch into `development`; `main` remains excluded.
- PR #167 is open against `development`. GitHub still reports `mergeable=false`, even after the feature branch's shared `docs/DEVELOPMENT_CHECKPOINT.md` and `docs/product/platform-missions-and-rewards.md` were made byte-identical to current development. The connector does not expose the underlying mergeability reason. No merge was attempted.
- The shared development checkpoint was restored to the exact development blob to avoid carrying an append-only shared-file delta. SPA-specific handoff and progress are maintained in this directory's `CHECKPOINT.md`.
- Added authentication and mutation-throttling assertions for all legacy tax-registry compatibility routes. Source review confirms delegated fiscal-memory/credential services perform tenant/workspace/member/permission/entitlement/branch checks, but this is not full end-to-end coverage.
- Exact source/test head `f741cb3ee27872e6f8d8145750782c5661f06814`: tests run `50138156797` pending/queued, MySQL run `50138156777` queued, security run `50138157179` queued. No results claimed.
- Prior PWA Chromium suite: 13/13 on unchanged code SHA `46bb243`.

## Current decision

**Do not merge yet.** The current PR mergeability flag is false and exact-head checks are not complete. Refresh the PR state and investigate any remaining merge conflict or repository-side merge restriction. Do not bypass GitHub's mergeability gate. Once GitHub reports conflict-free mergeability and all required checks pass, merge with a normal merge commit into `development` only. Keep `main` untouched.
