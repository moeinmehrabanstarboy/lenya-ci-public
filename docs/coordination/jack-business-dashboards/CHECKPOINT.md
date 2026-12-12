# Jack — Business Dashboards Recovery Checkpoint

## Verified repository state

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active work branch: `feature/lenya-business-dashboards-jack`
- Integration target: `development`
- Original merge base: `ad7fb51ea3d10cae8d208f21e28a356953de8ec8`
- Latest reviewed implementation snapshot: `22a70c7a4b5ec5c0f3a601cc06fafc3bffb3dc70` (documentation-only commits after implementation snapshot `8cb9c492fce5aba257abce283ca74356dc9ec67d`)
- Development HEAD at review: `b8ad290b66eef08286c673a53c11cf7b687aa774`
- Main HEAD at review: `e8a458e96ed9d49595469aaa0a87c5961a044729`
- Feature vs development: 105 commits ahead / 29 behind; diverged. Do not blindly rebase or merge.
- Estimated overall progress: 65%; implementation approximately 75%; final automated validation 0%.
- The prior checkpoint referenced implementation HEAD `2bd75eede7c29540ab6f82ababa6e7698d5667ec`; 38 commits have since accumulated on the Jack branch.

## Resume point

The existing Lenya Home and business dashboard entry foundation is implemented. Gaming owner/operator separation and limited invoice-payment flow have been added. The current work is the cross-vertical authorization, branch-selection, and regression audit; implementation is not yet validated for release.

## Confirmed product and security decisions

1. Lenya Home remains the authenticated `/dashboard` workspace center.
2. A business workspace with no active branch must route to the existing branch-management flow; it must not enter a dashboard that requires a missing branch.
3. Gaming, Hospitality, Restaurant/Cafe, and Store must use their existing backend services, routes, and shared finance system. Do not fork data or create parallel ledgers.
4. Owners retain their operational and configuration capabilities.
5. Gaming invoice receipt is separate from general finance visibility and management.
6. Gaming operators require both daily Gaming operation access and the narrow invoice-receipt permission; those permissions do not grant general finance access.
7. Gaming configuration is separate from daily operations. Existing authorized branch-manager and organization-manager scopes must remain intact.
8. Gaming management reports require the dedicated report permission.
9. An operator receives only the relevant invoice total, paid/remaining amount, currency, and status—not invoice line items, payment history, workspace-wide finance data, finance references, or ledger identifiers.
10. Operator payment destination selection fails closed unless one unambiguous active account and one active income category are configured for the current branch/currency and workspace.
11. Session end creates the invoice; payment is a separate auditable, idempotent shared-ledger transaction.
12. Gaming, Hospitality, and Restaurant use the authorized branch switcher. Store continues through shared Operations; do not invent a separate global selector until the intended aggregate-vs-branch semantics are settled.

## Implemented areas to preserve

- Lenya Home naming/navigation and business-specific dashboard entries.
- First-branch recovery from workspace cards.
- Return-to-Home links across the vertical dashboards, shared Operations, and operational reports.
- Branch switcher for Gaming, Hospitality, and Restaurant.
- Vertical-aware workspace-card read/write capabilities and read-only display.
- Gaming role permissions for operations, configuration, payment receipt, and reports.
- Limited operator invoice payload and destination resolution.
- Shared-ledger payment write path with branch authorization, bill locking, idempotency, and audit.
- Added Gaming workflow, Workspace permission, and Core Workspace frontend tests.

## Current review findings

- Workspace-card capability props are resolved server-side from the active Tenant/Workspace context and branch membership data.
- Store's `SharedOperationsService::pageData` applies Tenant/Workspace scoping and derives allowed active branch IDs. Branch-scoped users are constrained to their active assignments; shared customer/supplier directories are further filtered to parties referenced by documents in those branches.
- Store intentionally remains on shared Operations and has no separate branch switcher. Avoid creating a parallel selector or data path without a defined aggregate-vs-branch product decision.
- Hospitality and Restaurant `accessibleBranches` methods return only active branches in the current Tenant/Workspace/Organization. Workspace-wide roles see all applicable branches; organization managers see their organization; ordinary members see only assigned branches.
- Existing tests include Store route and tenant isolation coverage, branch-scoped party-directory denial, Restaurant branch-manager scope, Hospitality cross-branch denial, and branch-membership isolation. This is test inventory only; none has been executed in this session.
- Gaming service checks Tenant, Workspace, Organization, Branch, membership, and branch scope before exposing or mutating data.
- Gaming operator payment runs through the narrow `executeForGamingPayment` entry point; the shared ledger re-checks active membership, required Gaming permissions, subscription write entitlement, and branch access.
- Operator invoice response omits bill items and general financial references. Test coverage asserts these omissions and denies configuration/report access.
- Store relies on shared Operations branch scoping and inventory-management semantics; audit this carefully before changing UI behavior.
- Full four-vertical authorization and owner/operator parity have not yet been established.

## Validation status

- 17 Gaming feature test methods and 9 Workspace permission unit test methods are present, along with expanded frontend contract assertions.
- No current-HEAD test execution or green CI result is confirmed. Do not claim PHPUnit, Node, TypeScript, build, SQLite, MySQL, browser, or accessibility passes.
- No push workflow runs were returned for the latest reviewed HEAD `22a70c7a4b5ec5c0f3a601cc06fafc3bffb3dc70`.
- Gaming source-level security review is partial; dynamic and cross-vertical security testing remains.

## Next exact work

1. Continue with Store and Hospitality/Restaurant entry and branch-scope review, then verify owner and role capabilities across all verticals.
2. Review shared finance/report endpoints for branch scoping and unauthorized access; preserve the single shared ledger.
3. Add missing backend isolation and frontend interaction tests.
4. Run focused PHP and frontend tests first, then full SQLite/MySQL 8.4, static quality, build, browser/accessibility, and security workflows.
5. Record exact commit SHAs and results. Open a PR only after explicit owner approval; merge only after explicit approval.
6. Do not touch `main`, do not push directly to `development`, and do not delete, rename, rewrite, or force-push any existing branch.
