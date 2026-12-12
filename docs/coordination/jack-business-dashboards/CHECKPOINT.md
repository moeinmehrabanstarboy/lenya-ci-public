# Jack — Business Dashboards Recovery Checkpoint

## Repository state
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Working branch: `feature/lenya-business-dashboards-jack`
- Base branch: `development`
- Base commit: `ad7fb51ea3d10cae8d208f21e28a356953de8ec8`
- Last HEAD before this checkpoint update: `2bd75eede7c29540ab6f82ababa6e7698d5667ec`
- Current `development`: `7b3e803a0cf8b4d5db90ef1ae89ac1dc02a3352a` (2 unrelated commits ahead of base)
- Current `main`: `e8a458e96ed9d49595469aaa0a87c5961a044729`
- Latest STATUS commit: `9685648eeb23ceaf93071d424a3c964955d496a8`

## Last completed phase
Initial branch/governance setup, Lenya Home navigation foundation, Gaming owner/operator permission split, limited invoice payload, operator ledger receipt path, Gaming report/configuration denial, and first batch of automated test contracts.

## Locked product decisions
1. Lenya Home remains the central workspace center; it is not replaced by an industry dashboard.
2. A business workspace with zero branches sends its owner to the existing branch creation page. Once a branch exists, the workspace card links to its specialized vertical dashboard.
3. Gaming, Hospitality, Restaurant/Cafe, and Store keep their existing backend services and routes; no parallel vertical or finance system is to be created.
4. Owner retains all operational and configuration abilities, including operator tasks.
5. Ordinary Gaming operator role requires `gaming.manage` plus `gaming.payments.receive`; neither permission grants `finance.view` or `finance.manage`.
6. `gaming.configuration.manage` is separate. Ordinary operators cannot create/update tariffs, time packages, catalog services, or station configuration. Existing branch-manager and organization-manager branch-scoped configuration permissions are preserved.
7. Gaming reports require `reports.view`; invoice-only operators cannot access report page or JSON.
8. Operators see only the relevant invoice amount, paid amount, remaining amount, currency, and status; not line items, payment history, aggregate finance, accounts, categories, or ledger details.
9. Operator payment destination is resolved only when exactly one active branch-local account in invoice currency and one active income category exist. Ambiguous/missing configuration fails closed; no destination is invented.
10. Ending a Gaming session creates a bill only. Payment is a separate event linked to the shared ledger with idempotency and audit.

## Important implementation notes
- `RecordFinancialTransaction::executeForGamingPayment` is the narrow ledger entry point; it checks both Gaming operation and receipt permission and enforces branch access.
- Operator payment payload hashes exclude server-resolved account/category IDs, so retries return the original ledger entry even if an owner later changes payment configuration.
- `BuildVerticalOperationalReport` and `GamingCenterService::reportData` both enforce `reports.view` for Gaming.
- Workspace card `canWriteGaming` now reflects branch-manager/organization-manager assignment as well as workspace-level Gaming management, preventing false read-only badges.
- Existing shared Store/Operations live component now carries the Lenya Home return link; do not fork or duplicate its data model.

## Files changed so far
- Governance: `AGENTS.md`, `docs/coordination/branch-governance.md`.
- Backend: `GamingCenterController.php`, `HandleInertiaRequests.php`, `RecordFinancialTransaction.php`, `GamingCenterService.php`, `BuildVerticalOperationalReport.php`, `FinancialAccountAuthorization.php`, `WorkspacePermission.php`, `WorkspacePermissionCatalog.php`.
- Frontend: `WorkspaceCard.tsx`, `operations-live-page.tsx`, `dashboard.tsx`, four vertical live pages, `tenancy.ts`.
- Tests: `GamingSessionWorkflowTest.php`, `WorkspacePermissionTest.php`, `core-workspace.test.mjs`.
- Mission docs: `STATUS.md`, `CHECKPOINT.md`, `DECISIONS.md`.

## Tests / errors
- Tests added but not executed.
- Local clone failed due DNS resolution failure for `github.com`; therefore no PHP lint, PHPUnit, TypeScript, frontend contract, build, browser, or MySQL result is claimed.
- No GitHub Actions runs exist for the current branch HEAD under push or pull_request events.
- No PR created; governance requires owner approval for PR creation.

## Current branch comparison
- 65 commits ahead of original base; 2 commits behind current `development`.
- The two `development` commits are unrelated mobile Solutions-menu CSS and a frontend regression test. They were not merged into Jack's feature branch to avoid importing unrelated scope during development.
- `main` and `development` have received no Jack commits. PR #104 remains untouched.

## Next exact actions
1. Continue auditing Hospitality, Restaurant, Store, and shared finance route authorization; inspect onboarding and branch switching for each vertical.
2. Add/adjust any missing isolation and owner/operator tests without changing unrelated functionality.
3. Review all current diff patches for PHP/TypeScript syntax and contract consistency.
4. If owner approves PR creation, open a non-draft PR to `development` to trigger full repository CI, then inspect every workflow/job/log and fix failures on this branch.
5. Only after successful tests and security audit, report readiness; do not merge without explicit owner approval.
