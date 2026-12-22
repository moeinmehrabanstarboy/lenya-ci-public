# Identity, Access and Workspace Governance — Development Checkpoint

- Date: 2026-12-22
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Active branch: `feature/lenya-identity-access-governance-v2`
- Checkpoint commit: `47ae83fbdc8218aadb74aecd01ec6591b3a8fddb` (this document update will create the next commit)
- Branch creation base: `86aa3762671f5a6b6a9c64f0f5db4cb92c188773` on `development`.
- Latest observed refs during this continuation: `development=10b58492eae2775a596f53caf737d9437d9dbbd8`; `main=0339f608ea3055254128e7008210a1311838a14d`.
- The original `feature/lenya-identity-access-governance` branch already existed and was substantially diverged. This v2 branch was created to keep that branch untouched. Neither branch has been merged, rebased or cherry-picked into `development` or `main`.

## Delivered in this continuation

### Identity and authorization boundaries
- Persisted user enabled-state, active Tenant membership and active Workspace membership are rechecked at service boundaries rather than relying on stale in-memory models or request middleware alone.
- Transactional write paths lock actor, Tenant membership, Workspace membership and Branch scope in deterministic order where applicable.
- Hardened Workspace and Branch member administration, Tenant member status changes, invitation create/accept/decline, Tenant/Workspace switching, Workspace leave/restore, ownership transfer and transfer response.
- Added safe custom Workspace role update/copy routes and UI. Roles with any membership or invitation history are immutable, including inactive history. They can be copied into a new role; used roles cannot be edited or deleted. Copy/update operations are tenant/workspace-scoped, allow-list normalized, quota checked and audited.
- Removed duplicate custom-role create/delete route registrations and added the PATCH update and POST copy endpoints.

### Financial, operations and platform services
- Revalidated actor and branch scope inside financial document and cheque mutation transactions; payroll authorization and compensation branch scope now use persisted locked membership state.
- Applied lock-aware account/membership checks to shared operations, store catalog, gaming, hospitality, restaurant, manufacturing, procurement, project accounting, rental, industry workflows, loyalty and business-financial integration services.
- Revalidated subscription plan changes, cancellation/resume and personal-finance entitlement checks.
- Hardened API-token, SMS and webhook service actor boundaries.
- Hardened tax fiscal-memory, credential, provider-schema, invoice assignment and lifecycle-revision write services.
- Import processing revalidates the originating actor at upload, mapping, preparation, row-batch persistence, confirmation and processing stages. Export lease/finalization revalidates the original actor, scope and permission; an invalidated creator cannot finalize a private export.
- Scheduled financial and cheque reminders suppress or stop work for disabled/inactive actors or recipients. Hospitality due-stay notifications check recipient account, Tenant/Workspace and Branch/Workspace-wide eligibility. Points-expiry reminders skip disabled accounts. System-owned durable outbox delivery is kept distinct from user-attributed creation/finalization.

### AI and personal data
- AI session middleware rejects disabled accounts.
- AI tool permission filtering and invocation require enabled account, active Tenant membership and valid Workspace.
- Workspace knowledge read/delete paths revalidate account and Workspace access.
- Private/workspace AI memory, audit-event attribution, user activity and personal preference services use persisted actor state at service boundaries.

### Regression coverage added
- Custom role update/copy, immutable assigned-role behaviour and role audit events.
- Suspended Tenant and disabled account checks for workspace/branch membership, invitations, Tenant owner actions, ownership transfer, personal finance entitlement, financial cheque writes and subscription operations.
- Import/export creator revocation during queued processing, points ledger/reward reminders, activity event provenance, settings preference reads/writes, AI memory access, audit actor checks and scheduled hospitality recipient filtering.
- Relevant pre-existing AI, Tax and security tests in the branch base were retained.

### Documentation
- Added `docs/security/identity-route-permission-matrix.md` for source-level route, identity, role, Tenant, Workspace, branch, export and AI access boundaries. It explicitly states that a runtime `route:list` comparison is still pending.
- This checkpoint supplements the existing `docs/DEVELOPMENT_CHECKPOINT.md`; no historical entries were rewritten.

## Changed areas

- `app/Support/Workspaces/`, `app/Support/Financial/`
- `app/Services/Workspaces/`, `app/Services/Tenancy/`, `app/Services/Invitations/`
- `app/Services/Financial/`, `app/Services/Payroll/`, `app/Services/Subscriptions/`
- `app/Services/Operations/`, `app/Services/Gaming/`, `app/Services/Hospitality/`, `app/Services/Restaurant/`, `app/Services/Manufacturing/`, `app/Services/Procurement/`, `app/Services/Projects/`, `app/Services/Rental/`, `app/Services/IndustryWorkflows/`, `app/Services/Loyalty/`
- `app/Services/Integrations/`, `app/Services/DataExchange/`, `app/Services/Tax/`, `app/Services/Audit/`, `app/Services/UserActivity/`, `app/Services/UserPreferences/`, `app/Services/PlatformMissions/`
- `app/Ai/Core/`, `app/Ai/Knowledge/`, `app/Ai/Actions/`, `app/Ai/Memory/`
- `app/Console/Commands/`, `routes/web.php`, `routes/console.php`
- Corresponding regression tests under `tests/Feature/`
- `resources/js/pages/workspaces/members/index.tsx`
- `docs/security/identity-route-permission-matrix.md`, `docs/DEVELOPMENT_CHECKPOINT.md`, this checkpoint.

## Validation status

- No PHPUnit tests, migrations, formatter, PHPStan, TypeScript, frontend contract suite, production build, browser/accessibility checks, security scan or CI result has been run or is claimed as passing.
- This is intentional: implementation and test coverage are being completed before the consolidated final verification phase.
- The Tenant membership lifecycle test fixture was checked after insertion and moved back inside its test class; its closing class brace is present.
- The latest `development` delta after the branch base was reviewed. Its only overlapping backend file change was the cheque register's `workingCalendar` Inertia payload; this six-line change was selectively ported. Other newer Development files were not copied. No rebase/merge was performed.
- `main` was observed at `0339f608ea3055254128e7008210a1311838a14d`; no writes were directed to it.

## Remaining work

1. Finish source review of remaining direct-service and queued/scheduled user-attributed entry points. Keep system-owned durable outbox work clearly separated from actor-attributed actions.
2. Complete privacy export, analytics-consent and data-retention boundary documentation without assuming legal retention periods or physical erasure policy.
3. At the final stage, reconcile the full registered route inventory using local `php artisan route:list`, then compare all methods/middleware/controllers/services against the route matrix.
4. Run targeted feature tests, full PHPUnit, SQLite and MySQL concurrency suites, PHP static analysis/formatting, frontend contracts, TypeScript, production build, browser/accessibility checks and security checks. Record actual outputs and fix confirmed failures.

## Next exact action

Continue the source-level audit of the remaining scheduled and direct-service authorization paths; then finish privacy/export documentation. Keep all work on `feature/lenya-identity-access-governance-v2`. Do not rebase, merge, cherry-pick, open/merge a PR, or write to `development` or `main` without separate explicit authorization.

---

## Scheduled reminder provenance and recipient-state hardening — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `feature/lenya-identity-access-governance-v2`.
- Development HEAD observed at this review: `020b9c871d782056d631510a7c96e3a8f6362068`.
- Main HEAD observed at this review: `0339f608ea3055254128e7008210a1311838a14d` (unchanged by this work).
- Branch HEAD before this checkpoint update: `1e81545c8fc82bb9f2844adc379d4a863f7f0dfc`.
- Comparison at review: branch was 118 commits ahead / 45 behind current `development`; merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No merge, rebase, cherry-pick, PR creation/merge, or protected-branch write occurred.

### Delivered

- `SendFinancialDueReminders` no longer chooses an arbitrary active Workspace member as the apparent initiator of a scheduled system task.
- The reminder transaction locks and rechecks the live business Workspace and invokes `EntitlementService::assertCanWriteBusinessWorkspace` with the subscription lock. If the Workspace is archived, unavailable, or read-only due to plan quota, no reminder outbox item is created.
- SMS and webhook queue operations now receive a null actor under their explicit trusted system-operation path. SMS `created_by` and `sms.message.queued.actor_user_id` remain null; no unrelated human is falsely attributed. Transactional SMS settings, per-party consent, active webhook endpoint subscriptions, and the existing idempotency keys remain the delivery gates.
- The existing Financial due-reminder feature test now asserts the system provenance in both the SMS record and audit event. A plan-entitlement denial regression is still a useful addition if the final integration suite exposes a convenient fixture.
- `SendGrowthLeadFollowUpReminders` now reloads and locks the configured platform-admin recipient account within the same transaction before inserting a notification or reminder-delivery row. Missing or disabled recipients are skipped.
- `GrowthLeadReminderCommandTest` now includes a disabled user who is still present in the configured platform-admin allowlist and explicitly asserts that no notification or reminder-delivery row is created for that account.
- The route-permission matrix now documents both system-owned financial reminders and the locked recipient check for scheduled Growth CRM notifications.

### Reviewed scheduled recipient paths

- `DeliverChequeReminders` already locks and rechecks recipient account, active Tenant and Workspace membership, `cheques.view`, assigned Branch scope, and payroll-compensation visibility before inserting recipient-specific inbox rows.
- `NotifyExpiringPlatformPoints` already locks the persisted User and the exact points lot, skips disabled accounts, checks current remaining points, and prevents duplicate reminder rows.
- Loyalty campaign awards and points expiry are system-owned durable ledger operations; they verify Workspace/campaign state, quota, active loyalty membership, idempotency and ledger locks. The loyalty expiry loop clears its Tenant context after each item.
- Data import/export processing continues to revalidate user-attributed creators before row persistence or export finalization. SMS/Webhook delivery jobs remain system-owned outbox work and preserve their consent/endpoint, generation and idempotency checks.

### Files changed in this slice

- `app/Console/Commands/SendFinancialDueReminders.php`
- `app/Console/Commands/SendGrowthLeadFollowUpReminders.php`
- `tests/Feature/Financial/FinancialDueReminderCommandTest.php`
- `tests/Feature/Growth/GrowthLeadReminderCommandTest.php`
- `docs/security/identity-route-permission-matrix.md`
- This checkpoint.

### Validation status

- No PHPUnit tests, migrations, PHP formatter, PHPStan, TypeScript, frontend contract suite, production build, browser/accessibility checks, security scan or CI result has been run or is claimed as passing.
- The test cases were source-reviewed only; the consolidated verification phase remains deferred until implementation is complete.
- The current `development` branch continued advancing independently. No attempt was made to rebase or reconcile its 45-commit divergence during this task.

### Remaining work

1. Continue source review of remaining direct-service and queued-work boundaries, keeping user-attributed mutations distinct from accepted system-owned durable work.
2. At final local validation, generate the actual `php artisan route:list` output and reconcile every registered method, middleware, controller and service with `docs/security/identity-route-permission-matrix.md`.
3. Run targeted identity/authorization tests, full PHPUnit, SQLite and MySQL concurrency tests, PHP formatting/static analysis, frontend contracts, TypeScript, production build, browser/accessibility checks and security scans. Record exact results and repair confirmed failures.

### Next exact action

Continue the source review of remaining queued identity/knowledge and direct-service write boundaries. Keep every change on `feature/lenya-identity-access-governance-v2`; do not rebase, merge, cherry-pick, open/merge a PR, or write to `development` or `main` without separate explicit authorization.

---

## AI Knowledge queue archive fencing — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `feature/lenya-identity-access-governance-v2`.
- Branch HEAD before this checkpoint update: `bb35d3c60374c2f956bc92e66456da3be3af0643`.
- Latest observed `development`: `2b36c3733af55042f730aeefb820838f2837d0a5`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Current comparison: branch 124 commits ahead / 48 behind `development`, merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No rebase, merge, cherry-pick, PR operation, or protected-branch write occurred.

### Delivered

- `KnowledgeDocumentProcessor::claim` now locks the exact Tenant/Workspace row before the knowledge source row, matching the Workspace archive transaction's Workspace-first lock order.
- A pending knowledge source is not claimed when the Workspace is missing or archived. Active personal and business Workspaces remain supported. The source is moved to a terminal failed state with `processing_error_code=workspace_unavailable` and its processing timestamp cleared.
- The final chunk-persistence transaction now re-locks and rechecks the Workspace before touching chunks. If the Workspace became unavailable while extraction/parsing was running, the source is marked failed and no new chunks are published.
- Existing per-source attempt fencing, content checksum, file decryption, page provenance, untrusted-source metadata, encrypted chunk content, chunk limits, and source retention checks remain intact.
- Added `KnowledgeLifecycleTest` coverage for (a) not claiming an already archived Workspace source and (b) an archive committing during parser execution before final chunk persistence.

### Files changed in this slice

- `app/Ai/Knowledge/KnowledgeDocumentProcessor.php`
- `tests/Feature/Ai/KnowledgeLifecycleTest.php`
- `docs/security/identity-route-permission-matrix.md`
- This checkpoint.

### Validation status

- The two new AI Knowledge tests were added and source-reviewed only; they were not run.
- No PHPUnit suites, migrations, formatting, static analysis, TypeScript, frontend contracts, production build, browser/accessibility checks, security scan or CI results have been executed or are claimed as passing.
- The source was reviewed against `ArchiveBusinessWorkspace` lock ordering. Runtime lock/concurrency behavior still requires the final SQLite and MySQL test phase.

### Remaining work

1. Continue source review of remaining direct-service, queued and scheduled identity boundaries.
2. At final local validation, generate `php artisan route:list` and reconcile the complete registered route inventory against the source-level route permission matrix.
3. Run the final targeted and full test suites, SQLite/MySQL concurrency, formatter/static analysis, frontend contracts, TypeScript/build, browser/accessibility and security checks; record exact outcomes and remediate confirmed failures.

### Next exact action

Continue auditing any remaining direct-service or background operations that can create Workspace-owned data after access revocation or Workspace lifecycle changes. Keep all work on `feature/lenya-identity-access-governance-v2`; do not rebase, merge, cherry-pick, open/merge a PR, or write to `development` or `main` without separate explicit authorization.

---

## AI Workspace knowledge write-time identity revalidation — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `feature/lenya-identity-access-governance-v2`.
- Branch HEAD before this checkpoint update: `e5e5a968ad9353ae7ef598c767798af648c0e0c1`.
- Latest observed `development`: `2b0d35ecc64d88bc6e27f3e59d649b425374b3d2`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Current comparison: branch 139 commits ahead / 55 behind `development`, merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No rebase, merge, cherry-pick, PR operation, or protected-branch write occurred.

### Delivered

- `AiWorkspaceAccess::assertCanView` now uses a consistent write-transaction lock order: Workspace → persisted User → active Tenant membership → active Workspace membership. It checks the live database state rather than trusting a possibly stale User model or pivot snapshot.
- The Workspace row is locked in a transaction before checking account and membership rows, matching Workspace archive and lifecycle mutation lock ordering. `roleFor` also locks the membership row when called inside a transaction.
- `KnowledgeSourceManager` now repeats `assertCanManage` inside the final write transaction for synchronous/queued ingestion, text replacement, title update, reprocessing, version promotion, version restoration, and revisioned deletion. The helper also confirms that the active Tenant and Workspace remain the exact scope used by the preflight.
- The existing direct `delete` path already performed its `assertCanManage` inside the write transaction; it now benefits from the strengthened lock-based access guard.
- Active personal and business Workspaces remain eligible for AI knowledge access and processing. Only missing or archived Workspaces are rejected; no unrequested business-only restriction was introduced.
- Added `KnowledgeLifecycleTest::test_knowledge_write_access_rechecks_account_and_memberships_inside_transaction`, which verifies denial after an account is disabled, Tenant membership becomes inactive, or Workspace membership becomes inactive, even when an earlier preflight succeeded.
- The test callback for the archive-during-parser race now explicitly matches the parser method argument types.

### Files changed in this slice

- `app/Ai/Knowledge/AiWorkspaceAccess.php`
- `app/Ai/Knowledge/KnowledgeSourceManager.php`
- `app/Ai/Knowledge/KnowledgeDocumentProcessor.php`
- `tests/Feature/Ai/KnowledgeLifecycleTest.php`
- `docs/security/identity-route-permission-matrix.md`
- This checkpoint.

### Validation status

- The new authorization and lifecycle tests were added and source-reviewed only; they have not been executed.
- No PHPUnit suites, SQLite/MySQL concurrency tests, migrations, PHP formatter, PHPStan, TypeScript, frontend contracts, production build, browser/accessibility checks, security scan or CI result is claimed as passing.
- The source review confirms that the new AI access locks are acquired in the same Workspace-first order used by Workspace archive and that final source mutation transactions recheck the actor's scope before acquiring knowledge-source locks.

### Remaining work

1. Continue source review of any remaining direct-service and background operations that can create or mutate Workspace-owned data after account, membership, or Workspace lifecycle changes.
2. At final local validation, generate `php artisan route:list` and reconcile the full registered route/middleware/controller/service inventory against the source-level matrix.
3. Run targeted AI/identity regression tests, full PHPUnit, SQLite/MySQL concurrency, formatter/static analysis, frontend contracts, TypeScript/build, browser/accessibility and security checks; record actual outputs and remediate confirmed failures.

### Next exact action

Continue auditing the remaining direct-service write paths outside the AI Knowledge module. Keep all work on `feature/lenya-identity-access-governance-v2`; do not rebase, merge, cherry-pick, open/merge a PR, or write to `development` or `main` without separate explicit authorization.

---

## AI Knowledge write entitlement and transactional identity boundaries — 2026-12-21

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `feature/lenya-identity-access-governance-v2`.
- Branch HEAD before this checkpoint update: `1b8fb679d97cc7c404f219c5ce2ce771d7584f2d`.
- Latest observed `development`: `249699eddb0dac8040ef5297f6516f10bda7e7a7`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Current comparison: branch 151 commits ahead / 57 behind `development`, merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No rebase, merge, cherry-pick, PR operation, or protected-branch write occurred.

### Delivered

- Split `AiWorkspaceAccess` management capability from write entitlement:
  - `assertCanManage` remains a capability check for authorized management/catalog reads, so authorized users can still inspect knowledge when the Workspace is read-only.
  - New `assertCanWrite` also invokes the shared `WorkspacePermission::assert('workspace.manage')`, which enforces the existing business-Workspace plan quota and subscription lock.
- `KnowledgeSourceManager` now uses `assertCanWrite` for uploads, text replacement, title changes, reprocessing, version promotion/restoration and deletion. It repeats that write check inside the final transaction, after locking the Workspace and actor/membership chain, and verifies that the active Tenant and Workspace IDs have not changed.
- Read/list/version-history operations continue using the management capability without requiring a writable plan, preserving visibility in read-only Workspaces.
- The test Workspace helper now provisions a real Tenant subscription and upgrades it to the Growth plan rather than constructing an unsubscribed business Workspace.
- Added a regression test proving that a suspended subscription preserves authorized knowledge read/management access but denies AI knowledge writes through the plan entitlement.
- Existing transactional revalidation test now exercises the write guard after account disablement, Tenant suspension and Workspace membership deactivation.
- Corrected the AI Knowledge archive checkpoint wording: active personal Workspaces remain supported; only missing or archived Workspace contexts are rejected.

### Files changed in this slice

- `app/Ai/Knowledge/AiWorkspaceAccess.php`
- `app/Ai/Knowledge/KnowledgeSourceManager.php`
- `app/Ai/Knowledge/KnowledgeDocumentProcessor.php`
- `tests/Feature/Ai/KnowledgeLifecycleTest.php`
- `docs/security/identity-route-permission-matrix.md`
- This checkpoint.

### Validation status

- The new read-only-entitlement, transactional identity, archived-claim and archive-during-parsing regression tests have been added and source-reviewed only; they have not been run.
- No PHPUnit suites, SQLite/MySQL concurrency, migrations, PHP formatter, PHPStan, TypeScript, frontend contracts, production build, browser/accessibility checks, security scan or CI result is claimed as passing.
- Source review confirms all KnowledgeSourceManager write paths use the write-entitlement guard at preflight and transaction boundaries, while read/list paths remain capability-only.

### Remaining work

1. Continue auditing remaining direct-service write paths outside AI Knowledge and distinguish writable-plan checks from read-only management access.
2. At final local validation, generate `php artisan route:list` and reconcile the full route/middleware/controller/service inventory against the source-level matrix.
3. Run targeted identity/AI tests, full PHPUnit, SQLite/MySQL concurrency, formatting/static analysis, frontend contracts, TypeScript/build, browser/accessibility and security checks; record exact outputs and remediate confirmed failures.

### Next exact action

Continue reviewing remaining direct-service boundaries for missing account, membership, or write-entitlement revalidation. Keep all work on `feature/lenya-identity-access-governance-v2`; do not rebase, merge, cherry-pick, open/merge a PR, or write to `development` or `main` without separate explicit authorization.

---

## Business Workspace creation and branch transfer actor-boundary hardening — 2026-12-21

- Repository: moeinmehrabanstarboy/lenya-ci-public.
- Active branch: feature/lenya-identity-access-governance-v2.
- Branch HEAD before this checkpoint update: 0e486ba3ca516b0ce058e6f0a8053af738ab5244.
- Latest observed development: 72ee77b1033a2e79d09b8f4e4e4a0be58cec288c.
- Latest observed main: 0339f608ea3055254128e7008210a1311838a14d (unchanged).
- Current comparison: branch 163 commits ahead / 59 behind development, merge base 86aa3762671f5a6b6a9c64f0f5db4cb92c188773. No rebase, merge, cherry-pick, PR operation, or protected-branch write occurred.

### Delivered

- CreateBusinessWorkspace::execute now locks the persisted User row before the Tenant membership row and rejects a missing/disabled account. It then requires the actor's exact tenant_user owner membership to remain status=active before the subscription quota check or Workspace creation.
- Added BusinessWorkspaceCreationTest::test_direct_workspace_creation_rejects_disabled_owner_and_inactive_tenant_membership, covering direct service calls after account disablement and Tenant membership suspension. The test verifies no Workspace is created for either denied actor state.
- BranchOperationTransferService now checks the actor's persisted enabled account and active Tenant membership before both transfer listing and transfer mutations. It cannot fall through to branch-level viewer/manager roles when the account is disabled or Tenant membership is inactive.
- Branch transfer transaction paths lock Workspace → Organization → Branch(es) → transfer, followed by the persisted User and active Tenant/Workspace membership chain, then the specific organization-manager or branch-manager assignment used for authority. The branch-role rows are rechecked under lock in transactions.
- The service preserves branch scope, distinct source/destination approval, operation state transitions, inventory movement, plan entitlement checks, idempotency and audit behavior.
- Added BranchOperationTransferTest::test_branch_transfer_service_rejects_disabled_actor_and_inactive_tenant_membership, verifying both read/list and direct draft-creation calls are rejected for disabled accounts and inactive Tenant memberships, without creating a transfer.
- Updated the source-level route matrix with the /branches/{branch}/transfers/* identity boundary and both direct-service hardening findings.

### Files changed in this slice

- app/Services/Workspaces/CreateBusinessWorkspace.php
- tests/Feature/Workspaces/BusinessWorkspaceCreationTest.php
- app/Services/Workspaces/BranchOperationTransferService.php
- tests/Feature/Workspaces/BranchOperationTransferTest.php
- docs/security/identity-route-permission-matrix.md
- This checkpoint.

### Validation status

- The new direct-service business-Workspace and branch-transfer regression tests were added and source-reviewed only; they have not been run.
- No PHPUnit, SQLite/MySQL concurrency, formatter, static analysis, TypeScript, frontend contracts, production build, browser/accessibility checks, security scan or CI result is claimed as passing.
- Source review confirms that branch transfer list/mutation entry points call the persisted actor and active Tenant checks before checking workspace and branch roles, and business Workspace creation checks enabled owner and active Tenant-owner membership before quota/creation.

### Remaining work

1. Continue the direct-service identity audit for remaining specialized Workspace and cross-Workspace operations; distinguish safe reads from write/entitlement gates.
2. Reconcile every registered Laravel route against php artisan route:list at the final local validation stage.
3. Run targeted identity/branch/Workspace tests, full PHPUnit, SQLite/MySQL concurrency, formatting/static analysis, frontend contracts, TypeScript/build, browser/accessibility and security checks only at the consolidated final stage; record exact results and fix confirmed regressions.

### Next exact action

Continue source review of remaining direct-service boundaries, prioritizing specialized Workspace operations that are not already guarded by WorkspaceAuthorization or a locked service-specific actor context. Keep all work on feature/lenya-identity-access-governance-v2; do not rebase, merge, cherry-pick, open/merge a PR, or write to development or main without separate explicit authorization.

---

## Branch and vertical report identity gates — 2026-12-21

- Repository: moeinmehrabanstarboy/lenya-ci-public.
- Active branch: feature/lenya-identity-access-governance-v2.
- Branch HEAD before this checkpoint update: 5ce6e0f678ae3cd594a6bad2941e42cef9ec6451.
- Latest observed development: 4bf2bc331bd202110277840f0331ca1c296bab64.
- Latest observed main: 0339f608ea3055254128e7008210a1311838a14d (unchanged).
- Current comparison: branch 170 commits ahead / 62 behind development, merge base 86aa3762671f5a6b6a9c64f0f5db4cb92c188773. No rebase, merge, cherry-pick, PR operation, or protected-branch write occurred.

### Delivered

- BuildOrganizationBranchReport now requires both a persisted enabled account and an active Tenant membership before considering Workspace and Branch report permissions. An inactive historical tenant_user row no longer satisfies its Tenant gate.
- BuildVerticalOperationalReport now independently checks the persisted users.disabled_at state and active tenant_user membership before resolving Workspace membership, vertical permissions, Branch roles or report data.
- Existing role and data-scope behavior remains intact: Workspace report permissions, organization-manager role and branch-specific memberships are still resolved separately, and plan read-only status does not remove authorized read visibility.
- Added BranchReportAccessTest::test_branch_report_rejects_disabled_account_and_inactive_tenant_membership.
- Added OperationalReportsTest::test_vertical_report_service_rejects_disabled_actor_and_inactive_tenant_membership.
- Updated the route-permission matrix with the direct-service identity requirement for organization and vertical reports.

### Files changed in this slice

- app/Services/Workspaces/BuildOrganizationBranchReport.php
- app/Services/Workspaces/BuildVerticalOperationalReport.php
- tests/Feature/Workspaces/BranchReportAccessTest.php
- tests/Feature/VerticalReports/OperationalReportsTest.php
- docs/security/identity-route-permission-matrix.md
- This checkpoint.

### Validation status

- The two report identity regression tests were added and source-reviewed only; they have not been run.
- No PHPUnit, SQLite/MySQL concurrency, formatter, static analysis, TypeScript, frontend contracts, production build, browser/accessibility checks, security scan or CI result is claimed as passing.
- Source inspection of the remaining Workspace specialization services found that UpdateWorkspaceBrand, UploadWorkspaceBrandLogo, CreateBranch, UpdateBranch, DeleteBranch, UpdateBusinessWorkspace and UpdateOrganization delegate to WorkspaceAuthorization inside their transactions; organization summary and ownership-transfer summary reads also delegate to WorkspaceAuthorization. The resource-code generator is a transaction utility without a user actor parameter.

### Remaining work

1. Continue review of non-Workspace direct-service report/read paths and any specialized services that accept a User but do not use WorkspaceAuthorization.
2. Reconcile registered Laravel routes using php artisan route:list at the final local validation stage.
3. Run targeted identity/report/branch tests, full PHPUnit, SQLite/MySQL concurrency, formatter/static analysis, frontend contracts, TypeScript/build, browser/accessibility and security checks only at the consolidated final stage; record exact results and fix confirmed regressions.

### Next exact action

Continue reviewing remaining direct-service read and write boundaries outside the Workspace service directory, focusing on User-accepting report, dashboard and integration services. Keep all work on feature/lenya-identity-access-governance-v2; do not rebase, merge, cherry-pick, open/merge a PR, or write to development or main without separate explicit authorization.

---

## User Activity and subscription checkout actor-boundary hardening — 2026-12-21

- Repository: moeinmehrabanstarboy/lenya-ci-public.
- Active branch: feature/lenya-identity-access-governance-v2.
- Branch HEAD before this checkpoint update: 9a712aa47d213ae7c732e9494ab32c0f62813533.
- Latest observed development: a5937206a5d0b6a86060a818d925a73c55edc9c3.
- Latest observed main: 0339f608ea3055254128e7008210a1311838a14d (unchanged).
- Current comparison: branch 184 commits ahead / 71 behind development, merge base 86aa3762671f5a6b6a9c64f0f5db4cb92c188773. No rebase, merge, cherry-pick, PR operation, or protected-branch write occurred.

### Delivered

- BuildUserActivityCalendar now verifies that the requested Tenant matches the current Tenant context, reloads the persisted account, rejects disabled users, and requires active membership in the exact Tenant before returning a user's activity calendar.
- Added UserActivityCalendarTest::test_activity_calendar_service_rejects_disabled_and_inactive_tenant_users.
- VandarSubscriptionBillingService::beginAuthorization now verifies CurrentTenant context and, inside the consent/payment transaction, locks the persisted User and the exact active Tenant-owner membership before locking Tenant or creating a Payment/consent row. Disabled accounts, non-owner members and suspended Tenant owners cannot initiate a direct-debit mandate through a direct service call.
- Added VandarSubscriptionBillingTest::test_direct_debit_authorization_rejects_disabled_or_inactive_tenant_owners_at_service_boundary.
- StripeCheckoutService and VandarCheckoutService now receive the initiating User explicitly. Both perform a CurrentTenant match and a persisted enabled-account / active Tenant-owner preflight before provider checkout activity; each repeats the account and owner-membership checks under row locks inside the Payment creation transaction before locking Tenant and checking pending-payment idempotency.
- The Stripe checkout session retry path forwards the same actor when it recursively creates a replacement session.
- Updated CreateCheckoutController and CreateStripeCheckoutController to pass the authenticated User into the service boundaries.
- Updated StripeCheckoutTest fixtures to provision a real Tenant owner/active membership and pass the User; added a direct-service test rejecting disabled and inactive Tenant owners before any Stripe request or Payment insertion.
- Updated VandarCheckoutTest to pass the actor consistently; added a direct-service test rejecting disabled and inactive Tenant owners before any Vandar request or Payment insertion.
- Updated the payment route-permission matrix to document service-level owner and identity verification for both Stripe and Vandar checkout, in addition to the existing refund and provider-callback guarantees.

### Files changed in this slice

- app/Services/UserActivity/BuildUserActivityCalendar.php
- tests/Feature/UserActivity/UserActivityCalendarTest.php
- app/Services/Payments/VandarSubscriptionBillingService.php
- tests/Feature/Payments/VandarSubscriptionBillingTest.php
- app/Services/Payments/StripeCheckoutService.php
- app/Services/Payments/VandarCheckoutService.php
- app/Http/Controllers/Payments/CreateCheckoutController.php
- app/Http/Controllers/Payments/CreateStripeCheckoutController.php
- tests/Feature/Payments/StripeCheckoutTest.php
- tests/Feature/Payments/VandarCheckoutTest.php
- docs/security/identity-route-permission-matrix.md
- This checkpoint.

### Validation status

- All new/updated activity, Stripe, Vandar checkout and Vandar direct-debit tests are source-reviewed only and have not been run.
- No PHPUnit, SQLite/MySQL concurrency, formatter, static analysis, TypeScript, frontend contracts, production build, browser/accessibility checks, security scan or CI result is claimed as passing.
- Call-site inspection confirms the two checkout Controllers and the Stripe retry path pass the actor using the updated signatures; feature tests have been updated to use a provisioned active Tenant owner.
- Main remains at 0339f608ea3055254128e7008210a1311838a14d; development advanced independently. No branch synchronization or merge was attempted.

### Remaining work

1. Continue the direct-service audit for report, settings, integration and platform-admin operations that accept a User or Tenant but may only rely on route middleware.
2. Reconcile registered Laravel routes using php artisan route:list at the final local validation stage.
3. Run targeted identity/payment/activity tests, full PHPUnit, SQLite/MySQL concurrency, formatting/static analysis, frontend contracts, TypeScript/build, browser/accessibility and security checks only at the consolidated final stage; record actual outputs and remediate confirmed failures.

### Next exact action

Continue reviewing direct-service account and Tenant identity boundaries in settings/profile, integration administration and platform-admin services. Keep all work on feature/lenya-identity-access-governance-v2; do not rebase, merge, cherry-pick, open/merge a PR, or write to development or main without separate explicit authorization.




---

## Identity governance continuation — personal finance, storage, privacy export and checkout ownership — 2026-12-22

- Last implementation commit before this checkpoint update: `ffbd0fe39027b489cb754feeb72d47a8846a8163`; later concurrent commits also updated activity/payment ownership and checkpoint documentation.
- Branch creation base: `86aa3762671f5a6b6a9c64f0f5db4cb92c188773` on `development`.
- Last observed refs at this review: `development=c68dc27f60586a9eb0616b7d853198147b1f0837`; `main=0339f608ea3055254128e7008210a1311838a14d`.
- v2 remains isolated and diverged from current development (last comparison: 188 ahead / 73 behind, common base is the branch creation commit). No rebase, merge, cherry-pick or PR action occurred.

### Additional implementation completed

- Personal-finance scope rejects disabled accounts and inactive Tenant membership when called directly, including stale User models. Business Workspaces are included only when the same account has an active owner membership in the same Tenant.
- Storage reservations lock and validate the creator's enabled User, active Tenant membership, exact non-archived Workspace and active Workspace membership before quota cleanup/reservation creation. `commitReservation` repeats the stored creator/scope checks before converting the reservation to a stored-file row.
- System cleanup release paths remain independent of live user status, so expired reservations and deleted-file cleanup are not blocked by account disablement.
- Account export includes allow-listed account preferences and unexpired private AI memories owned by the account. It excludes shared conversations, expired memories, arbitrary internal metadata/IDs, shared Workspace records, credentials, sessions and 2FA secrets. Analytics export is bounded by the configured retention window and row cap; consent updates reject disabled accounts.
- Profile and avatar update/delete paths recheck the account under lock and retain the history-based physical-deletion guard.
- Platform telemetry persistence locks the persisted User and requires both an enabled account and explicit analytics consent.
- Stripe and Vandar checkout services receive the initiating User explicitly, require the exact active Tenant context, enabled account and active Tenant-owner membership, and recheck identity under row locks before Payment creation. Controller and retry call sites pass the actor; direct-service disabled/suspended-owner tests are present.
- API-token authentication rejects disabled accounts and inactive Tenant memberships at token middleware level. The API token regression test file has a single valid class terminator after structural cleanup.
- Storage, personal finance, checkout, privacy export and telemetry boundaries are documented in the identity route-permission matrix.

### New regression coverage

- `PersonalFinanceWorkspaceScopeTest`: disabled stale User and suspended Tenant membership are rejected.
- `TenantStorageQuotaIdentityTest`: disabled account, suspended Tenant and Workspace membership revocation between reserve/commit are rejected.
- `IntelligenceAnalyticsConsentTest`: disabled accounts cannot record telemetry even with prior consent; privacy export and consent paths have expanded coverage.
- `StripeCheckoutTest` / `VandarCheckoutTest`: direct service calls reject disabled accounts and inactive Tenant owners before provider requests or Payment creation.
- `PublicApiTokenAccessTest`: disabled account and inactive Tenant membership token requests are rejected.

### Validation status

- A source-level structural review found and fixed duplicate class terminators in the custom-role, points, ownership-transfer, invitation, profile and API-token regression files. The API-token regression file now has one class terminator and no duplicate test method names.
- These tests are source-added only; **no tests have been executed**.
- No PHPUnit suite, migrations, formatter/Pint, PHPStan, TypeScript, frontend contracts, production build, browser/accessibility checks, security scan or CI result is claimed as passing.
- Full runtime `php artisan route:list` reconciliation remains a final-stage task.

### Remaining work

1. Continue source review of remaining direct-service Tenant billing/account management, integration and platform-admin boundaries, distinguishing user-attributed creation from system-owned callbacks/reconciliation/outbox jobs.
2. Run local `php artisan route:list` and reconcile every registered route/middleware/controller/service during the final verification stage.
3. At the final stage run targeted tests, full PHPUnit, SQLite/MySQL concurrency, static analysis/formatting, frontend contracts, TypeScript/build, browser/accessibility and security checks; record actual outputs.

### Next exact action

Continue reviewing remaining interactive Tenant and billing service boundaries while preserving system-owned callback and reconciliation behavior. Keep all work on `feature/lenya-identity-access-governance-v2`; do not rebase, merge, cherry-pick, open/merge a PR, or write to `development` or `main` without separate explicit authorization.

---

## Security settings account-state revalidation — 2026-12-22

- Repository: moeinmehrabanstarboy/lenya-ci-public.
- Active branch: feature/lenya-identity-access-governance-v2.
- Branch HEAD before this checkpoint update: f06c88a3030ae5dcd43e19c69d27540a4587e944.
- Latest observed development: b130d0f0ad0428c0b4c7c7bc61fbfe7fef355298.
- Latest observed main: 0339f608ea3055254128e7008210a1311838a14d (unchanged).
- Current comparison: branch 195 commits ahead / 75 behind development, merge base 86aa3762671f5a6b6a9c64f0f5db4cb92c188773. No rebase, merge, cherry-pick, PR operation, or protected-branch write occurred.

### Delivered

- SecurityController password updates now run within a transaction that locks the persisted User row and rejects a disabled account before calling the existing logout-other-devices flow, writing the new password hash, updating the current session password hash, or revoking other sessions.
- Single-session and all-session revocation paths now use the same locked account check inside their mutation transaction. A User object loaded before a concurrent account disablement cannot authorize a later password or session mutation.
- Added SecurityTest::test_password_update_rechecks_persisted_disabled_state_after_the_authenticated_user_was_loaded. The test loads the account into the auth guard, disables the persisted account afterward, and expects the password update to be denied while the original password hash remains intact.
- Added ActiveSessionManagementTest::test_session_revocation_rechecks_persisted_disabled_state_after_the_authenticated_user_was_loaded. The test verifies that a disabled account cannot revoke another session after its in-memory authenticated User was loaded, and that the target session remains present.
- Updated the identity route-permission matrix for password change and both session-revocation routes.

### Files changed in this slice

- app/Http/Controllers/Settings/SecurityController.php
- tests/Feature/Settings/SecurityTest.php
- tests/Feature/Settings/ActiveSessionManagementTest.php
- docs/security/identity-route-permission-matrix.md
- This checkpoint.

### Validation status

- The two new security-settings regression tests were source-reviewed only; they have not been run.
- No PHPUnit, SQLite/MySQL concurrency, formatter, static analysis, TypeScript, frontend contracts, production build, browser/accessibility checks, security scan or CI result is claimed as passing.
- Source review confirms the three sensitive SecurityController mutations use one shared helper that locks the persisted account row and rejects disabled state before performing effects.
- The branch advanced independently with documentation-only Checkpoint updates while this slice was in progress. The latest source files were re-read against the current branch before this append.

### Remaining work

1. Continue the remaining direct-service Tenant billing/account and platform-admin review, preserving system-owned callback/reconciliation boundaries.
2. Generate the actual php artisan route:list output in the local project and reconcile every registered route/middleware/controller/service against the route-permission matrix.
3. At the final validation stage run targeted identity/security/payment tests, full PHPUnit, SQLite/MySQL concurrency, PHP formatter/static analysis, frontend contracts, TypeScript/build, browser/accessibility and security checks; record exact outputs and remediate confirmed failures.

### Next exact action

Continue the remaining direct-service Tenant billing/account and platform-admin audit, then perform the consolidated final verification phase. Keep all work on feature/lenya-identity-access-governance-v2; do not rebase, merge, cherry-pick, open/merge a PR, or write to development or main without separate explicit authorization.

---

## Platform administrator account-state and announcement write hardening — 2026-12-22

- Repository: moeinmehrabanstarboy/lenya-ci-public.
- Active branch: feature/lenya-identity-access-governance-v2.
- Branch HEAD before this checkpoint update: 4e051771bcd0c23129acfb9586da66c158fe66e9.
- Latest observed development: c1478b378b9b276f72e0b46b0377fb523f61d3b9.
- Latest observed main: 0339f608ea3055254128e7008210a1311838a14d (unchanged).
- Current comparison: branch 200 commits ahead / 80 behind development, merge base 86aa3762671f5a6b6a9c64f0f5db4cb92c188773. No rebase, merge, cherry-pick, PR operation, or protected-branch write occurred.

### Delivered

- EnsureGrowthPlatformAdmin now checks both the configured platform-admin allowlist and the persisted database state of the account. An allowlisted account with disabled_at set is denied even when the request's already-loaded User model is stale.
- PlatformAnnouncementController::index revalidates the enabled account and current allowlist before returning platform announcement history.
- PlatformAnnouncementController::store repeats the same check inside the write transaction and locks the actor's persisted User row before creating the announcement and inserting recipient rows. A concurrent account disablement after middleware authorization aborts publication.
- Added GrowthAccessTest::test_disabled_allowlisted_admin_is_denied_using_persisted_account_state.
- Added GrowthAccessTest::test_announcement_write_rechecks_admin_account_after_middleware_authorization. The test changes disabled_at after the allowlist middleware's database query succeeds, then verifies that the controller transaction denies the announcement and inserts no announcement row.
- Updated docs/security/identity-route-permission-matrix.md with persisted account checks for the platform-admin middleware and write-time enforcement for announcement publishing.

### Files changed in this slice

- app/Http/Middleware/EnsureGrowthPlatformAdmin.php
- app/Http/Controllers/Growth/PlatformAnnouncementController.php
- tests/Feature/Growth/GrowthAccessTest.php
- docs/security/identity-route-permission-matrix.md
- This checkpoint.

### Validation status

- The two new Growth platform-admin regression tests were source-reviewed only; they have not been run.
- No PHPUnit, SQLite/MySQL concurrency, formatter, static analysis, TypeScript, frontend contracts, production build, browser/accessibility checks, security scan or CI result is claimed as passing.
- Source review confirms the announcement write revalidates the actor within its transaction, not only in route middleware.
- Main remains unchanged. Development continued advancing independently; no branch synchronization or integration was attempted.

### Remaining work

1. Continue reviewing remaining platform-admin write controllers and account-owned settings/report paths where authorization may otherwise depend on route middleware.
2. Generate the actual php artisan route:list output in the local project and reconcile every registered route/middleware/controller/service against the matrix.
3. Run targeted identity, settings, platform-admin and payment tests, full PHPUnit, SQLite/MySQL concurrency, PHP formatter/static analysis, frontend contracts, TypeScript/build, browser/accessibility and security checks only at the consolidated final stage; record actual results and remediate confirmed failures.

### Next exact action

Continue auditing platform-admin write controllers for a missing persisted actor check at the transaction boundary. Keep all work on feature/lenya-identity-access-governance-v2; do not rebase, merge, cherry-pick, open/merge a PR, or write to development or main without separate explicit authorization.



---

## Growth platform-admin transaction coverage continuation — 2026-12-22

- Repository: `moeinmehrabanstarboy/lenya-ci-public`.
- Active branch: `feature/lenya-identity-access-governance-v2`.
- Branch HEAD before this documentation update: `b824b14be39d34439acba7905a451dea03b505df`.
- Latest observed `development`: `15b0b84bdf9513797ca22b0085b08532cb0b55f2`.
- Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Comparison at this checkpoint: 228 commits ahead / 87 behind `development`, merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. The branch remains intentionally diverged; no merge, rebase, cherry-pick, PR operation or protected-branch write occurred.

### Delivered

- Growth lead operations now re-read and row-lock the enabled allowlisted platform administrator inside each mutation transaction: assignment, follow-up scheduling/completion, reminder-read state, stage changes, bulk updates and notes.
- Growth lead conversion recording and reversals now perform the same actor check before locking the lead/conversion rows.
- Growth landing-page content edits, version restore, submit-for-review and review decisions now revalidate the actor under lock at the start of their mutation transactions.
- Growth media upload, metadata update and deletion now revalidate the actor in their transactions. Preview also rechecks persisted admin state before streaming; the upload actor ID is captured before entering its transaction.
- Growth experiments and Growth industry updates now lock and revalidate the actor before mutation.
- Demo-sandbox runs recheck the enabled actor before execution and again in the session/audit transaction. The read-only Growth marketing agent rechecks before reading aggregated admin data and before writing its audit event; its system prompt continues to prohibit execution of actions or external contact.
- Lenya Club settings, levels, poster templates, game scenarios and badges now use a shared transaction helper that locks the persisted actor and keeps the audit event in the same transaction. Update operations lock their target rows before checking state and persisting changes.
- Source review confirmed the existing Platform Article and Platform Mission admin mutation handlers also have actor row-lock checks inside their transactions. Plan catalog, campaign spend and announcement writes retain their previously documented checks.

### Files changed in this continuation

- `app/Http/Controllers/Growth/GrowthLeadController.php`
- `app/Http/Controllers/Growth/GrowthLeadConversionController.php`
- `app/Http/Controllers/Growth/GrowthContentController.php`
- `app/Http/Controllers/Growth/GrowthMediaController.php`
- `app/Http/Controllers/Growth/GrowthExperimentController.php`
- `app/Http/Controllers/Growth/GrowthIndustryController.php`
- `app/Http/Controllers/Growth/GrowthDemoController.php`
- `app/Http/Controllers/Growth/GrowthMarketingAgentController.php`
- `app/Http/Controllers/Growth/LenyaClubAdminController.php`
- `docs/security/identity-route-permission-matrix.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- This checkpoint.

### Validation status

- The changed PHP files and related handlers were re-read from the feature branch for source-level inspection.
- No PHPUnit, migration, formatter/Pint, PHPStan, TypeScript, frontend build, browser/accessibility check, security scan or local `php artisan route:list` run was performed for this slice. The final consolidated test stage remains intentionally deferred; no passing result is claimed.
- CI results for the new branch head have not been treated as validation. Previous CI failures remain unresolved until their logs and final reruns are examined.

### Remaining work

1. Continue the pending direct-service review for interactive Tenant billing/account management and user-attributed integrations. Preserve system-owned payment callbacks, reconciliation, outbox delivery and cleanup operations.
2. Complete route inventory using the target local Laravel `route:list` output and reconcile every route, middleware, controller and service with the matrix.
3. Add/finish any remaining concurrency regression coverage, then run the consolidated identity, Workspace lifecycle, Tenant isolation, authorization, payment, migration, static-analysis, frontend, accessibility and security suites. Record exact outputs and remediate failures.

### Next exact action

Continue the direct-service audit and check for user-attributed writes that bypass controller-level platform-admin checks. Remain on `feature/lenya-identity-access-governance-v2`; do not rebase, merge, cherry-pick, create/merge a PR or write to `development` or `main` without separate explicit authorization.

---

## Tenant context switch persisted identity and membership locking — 2026-12-22

- Repository: moeinmehrabanstarboy/lenya-ci-public.
- Active branch: feature/lenya-identity-access-governance-v2.
- Branch HEAD before this Checkpoint update: 49f2c902b559d6c0311c7304bd79d113eb95694d.
- Latest observed development: 96f0c501fe05f650dbc23b50f427153a7721f0b8.
- Latest observed main: 0339f608ea3055254128e7008210a1311838a14d (unchanged).
- Current comparison: branch 240 commits ahead / 90 behind development, merge base 86aa3762671f5a6b6a9c64f0f5db2cb92c188773. No rebase, merge, cherry-pick, PR operation, or protected-branch write occurred.

### Delivered

- SwitchCurrentTenant now revalidates the persisted account and exact target Tenant membership inside a transaction.
- The transaction locks the User row, then the target tenant_user row with status=active, then the target Tenant row. A disabled account or suspended/missing membership is rejected before the session Tenant context is changed.
- The Tenant-switch audit event is now recorded inside the same transaction that holds the account, membership and Tenant locks, so the actor's identity and audit provenance remain consistent through the durable operation.
- Added TenantMembershipLifecycleTest::test_tenant_switch_service_rejects_disabled_accounts_and_inactive_memberships, covering direct service invocation with an account disabled and with the target Tenant membership inactive.
- Updated docs/security/identity-route-permission-matrix.md to document the service-level identity and membership transaction for POST /tenant/switch.

### Related lifecycle audit confirmed

- AcceptWorkspaceInvitation locks and checks the persisted User row, rejects disabled accounts and refuses to revive an inactive Tenant membership as a side effect of invitation acceptance.
- DeclineWorkspaceInvitation rejects a disabled persisted account; decline remains available to the intended invitation recipient even when they do not yet belong to the target Tenant.
- LeaveWorkspace locks the Workspace, User, active Tenant membership and Workspace membership before deactivating active Branch and Workspace membership history.
- RestoreBusinessWorkspace locks and validates enabled User, active Tenant membership and active Workspace-owner membership before entitlement and restoration.
- RespondToWorkspaceOwnershipTransfer locks the intended recipient account, validates the recipient identity and, for acceptance, requires active Tenant and Workspace membership before changing owner roles.
- TransferWorkspaceOwnership and cancel operations continue to use WorkspaceAuthorization and transaction-scoped owner/membership locks.

### Files changed in this slice

- app/Services/Tenancy/SwitchCurrentTenant.php
- tests/Feature/Tenancy/TenantMembershipLifecycleTest.php
- docs/security/identity-route-permission-matrix.md
- This Checkpoint.

### Validation status

- The new direct Tenant-switch regression test was added and source-reviewed only; it has not been run.
- No PHPUnit suites, SQLite/MySQL concurrency tests, formatter, static analysis, migrations, frontend contracts, TypeScript, production build, browser/accessibility checks, security scan or CI result is claimed as passing.
- Source inspection confirms the Tenant switch audit is recorded before the identity transaction releases its locks.
- Main remains unchanged. Development advanced independently; no attempt was made to rebase or merge this feature branch.

### Remaining work

1. Continue the direct-service review of remaining public/user-attributed integration and account-data read/write paths where route middleware might be the only identity boundary.
2. Generate the actual php artisan route:list output in the local project and reconcile every registered route/middleware/controller/service against the route-permission matrix.
3. Run targeted identity, invitation, Workspace lifecycle and Tenant-switch tests, then the full PHPUnit, SQLite/MySQL concurrency, formatter/static analysis, frontend contracts, TypeScript/build, browser/accessibility and security suites at the consolidated final stage. Record actual outcomes and repair confirmed failures.

### Next exact action

Continue auditing public/user-attributed integration boundaries, then finish route-list reconciliation and the consolidated test stage. Keep all work on feature/lenya-identity-access-governance-v2; do not rebase, merge, cherry-pick, open/merge a PR, or write to development or main without separate explicit authorization.



---

## Direct integration and product-feedback identity hardening — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD before this documentation update: `5fd706640439e42d888078ff7819a90c48994932`.
- Latest observed `origin/development`: `96f0c501fe05f650dbc23b50f427153a7721f0b8`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Feature branch comparison: 241 commits ahead / 90 behind `development`, merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. The branch remains deliberately divergent. No merge, rebase, cherry-pick, pull request operation or protected-branch write occurred.

### Delivered in this slice

- `WebhookService::createEndpoint` now performs an authorization/permission preflight before DNS resolution, avoiding resolver work for callers without current write access. The actor, active Tenant membership, active Workspace membership, Workspace state and permission are rechecked under row locks inside the endpoint-creation transaction before entitlement and database mutation.
- Existing API-token, SMS and remaining Webhook user-attributed writes were source-reviewed for in-transaction account and membership validation. Queue delivery, provider receipts, delivery-report application and retry/failure callbacks remain separate system-owned operations; they were not converted into user operations.
- `ProductFeedbackController::store` now locks the authenticated account and rejects disabled/missing accounts. When feedback is scoped to a Tenant or Workspace, it also locks and verifies active Tenant membership, a non-archived Workspace belonging to that Tenant, and active Workspace membership before storing the server-attributed feedback row.
- Support-category telemetry is recorded in the same transaction as the feedback row.
- Added `ProductFeedbackTest::test_disabled_account_cannot_submit_product_feedback` as a regression test.

### Files changed in this slice

- `app/Services/Integrations/WebhookService.php`
- `app/Http/Controllers/Settings/ProductFeedbackController.php`
- `tests/Feature/Settings/ProductFeedbackTest.php`
- This checkpoint.
- `docs/security/identity-route-permission-matrix.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

No migration or new route was required.

### Validation status

- The changed service, controller, regression test and routes were re-read from the active feature branch after writes.
- The new regression test has not been executed.
- No PHPUnit suite, MySQL/SQLite concurrency run, migration check, Pint, PHPStan, frontend contract/build, browser/accessibility review, security scan or successful CI run is claimed. CI lookup for the observed feature HEAD returned no workflow runs.
- Full runtime route inventory remains unavailable from the GitHub-only environment; the final `php artisan route:list` reconciliation is still pending local execution.

### Remaining work

1. Continue the direct-service audit of the remaining integration and account-data paths, with special focus on verifying every `trustedOperation`/system-only callsite and preserving provider callbacks, queue workers and outbox delivery semantics.
2. Reconcile the full runtime route list against the permission matrix after local execution.
3. Run the consolidated authorization, identity, Tenant/Workspace isolation, ownership transfer, membership lifecycle, Workspace closure, account deletion/anonymization, concurrency, migration, static-analysis, frontend, accessibility and security checks. Record exact outcomes and repair confirmed failures.

### Next exact action

Continue tracing all SMS/Webhook trusted-operation callsites and user-attributed service writes. Stay on `feature/lenya-identity-access-governance-v2`; do not rebase, merge, cherry-pick, create/merge a PR, or write to `development` or `main` without separate explicit authorization.

---

## Tenant context switch transactional membership guard — 2026-12-22

- Repository: moeinmehrabanstarboy/lenya-ci-public.
- Active branch: feature/lenya-identity-access-governance-v2.
- Branch HEAD before this Checkpoint update: 8857eed46a32047551d374ac8329bee165473c2b.
- Latest observed development: 96f0c501fe05f650dbc23b50f427153a7721f0b8.
- Latest observed main: 0339f608ea3055254128e7008210a1311838a14d (unchanged).
- Current comparison: branch 245 commits ahead / 90 behind development; merge base 86aa3762671f5a6b6a9c64f0f5db4cb92c188773. No rebase, merge, cherry-pick, PR operation, or protected-branch write occurred.

### Delivered

- SwitchCurrentTenant now revalidates the persisted User and exact target Tenant membership within one transaction.
- The transaction locks the User row, requires the exact tenant_user membership to have status=active, then locks the Tenant row. Disabled accounts and inactive or missing memberships are rejected before session context changes.
- The tenant.switched audit event is now written before that transaction releases its identity and Tenant locks, keeping actor provenance consistent through the durable operation.
- Added TenantMembershipLifecycleTest::test_tenant_switch_service_rejects_disabled_accounts_and_inactive_memberships to cover direct service calls for a disabled account and a suspended target Tenant membership.
- Updated docs/security/identity-route-permission-matrix.md to document the transaction-scoped identity guard for POST /tenant/switch.

### Related lifecycle checks reviewed

- AcceptWorkspaceInvitation locks and checks the persisted User row, rejects disabled accounts, and does not reactivate a suspended Tenant membership as a side effect.
- DeclineWorkspaceInvitation rejects a disabled persisted account while still allowing the intended invitation recipient to decline before joining the Tenant.
- LeaveWorkspace and RestoreBusinessWorkspace lock and validate the persisted User and active Tenant/Workspace membership before changing membership or Workspace state.
- RespondToWorkspaceOwnershipTransfer validates the intended recipient account and requires active Tenant/Workspace membership before acceptance.
- Transfer and cancellation services continue to use WorkspaceAuthorization and transaction-scoped membership/owner locks.

### Files changed in this slice

- app/Services/Tenancy/SwitchCurrentTenant.php
- tests/Feature/Tenancy/TenantMembershipLifecycleTest.php
- docs/security/identity-route-permission-matrix.md
- This Checkpoint.

### Validation status

- The new Tenant-switch regression test was source-reviewed only and has not been executed.
- No PHPUnit, SQLite/MySQL concurrency, formatter, static analysis, migrations, frontend contracts, TypeScript, production build, browser/accessibility checks, security scan, or CI result is claimed as passing.
- The account, membership, Tenant, and audit operations are now inside the same database transaction; session regeneration and CurrentTenant in-memory context update happen only after successful transaction completion.

### Remaining work

1. Finish review of user-attributed integration and API-token boundaries; preserve the distinction between human-initiated writes and system-owned callbacks/outbox delivery.
2. Generate php artisan route:list in the local project and reconcile all registered routes, middleware, controllers and services against the permission matrix.
3. Run the consolidated targeted and full test/validation phase only after implementation is complete; record real results and remediate failures.

### Next exact action

Continue the remaining API-token, public API, import/export and provider callback review. Keep all work on feature/lenya-identity-access-governance-v2; do not rebase, merge, cherry-pick, open/merge a PR, or write to development or main without separate explicit authorization.



---

## SMS/Webhook callsite and regression coverage follow-up — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD before this documentation update: `8857eed46a32047551d374ac8329bee165473c2b`.
- Latest observed `origin/development`: `96f0c501fe05f650dbc23b50f427153a7721f0b8`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison: 245 commits ahead / 90 behind `development`; merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No branch synchronization or protected-branch change occurred.

### Callsite review

- Workspace SMS settings, template, consent, single-send and bulk-send endpoints pass the authenticated User to `SmsService`; user-attributed service methods run context/permission checks inside their transaction.
- Webhook Workspace web routes and token-authenticated API v1 routes pass the authenticated token owner to the same service. The API routes additionally require the `webhooks:manage` token scope.
- SMS delivery reports are accepted only through the dedicated signed-callback middleware. SMS delivery/report jobs and Webhook delivery/failure jobs are system-owned worker operations; they do not impersonate an interactive user.
- API-token feature tests already include disabled-account and inactive-Tenant-membership rejection.

### Regression coverage added

- `WebhookDeliveryQueueTest::test_endpoint_creation_rejects_disabled_actor_before_dns_resolution` verifies that a disabled account is rejected before the URL policy performs DNS resolution, and that no Endpoint row is created.
- `ProductFeedbackTest::test_disabled_account_cannot_submit_product_feedback` verifies that a disabled account cannot create a feedback row.
- Both tests are source-added only and remain unexecuted pending the consolidated final test stage.

### Files changed since previous checkpoint section

- `app/Services/Integrations/WebhookService.php`
- `app/Http/Controllers/Settings/ProductFeedbackController.php`
- `tests/Feature/Integrations/WebhookDeliveryQueueTest.php`
- `tests/Feature/Settings/ProductFeedbackTest.php`
- This checkpoint.
- `docs/security/identity-route-permission-matrix.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Validation status and next steps

- Route/controller/service relationships and test source were re-read from the active branch.
- No tests, local route listing, migration checks, static analysis, formatting, build, browser/accessibility review or security scan have been run.
- Continue source review of remaining direct services and account-data endpoints. Then reconcile the matrix with local `php artisan route:list` and run the full consolidated validation suite.

### Next exact action

Continue the remaining identity/access service audit. Stay on `feature/lenya-identity-access-governance-v2`; do not merge, rebase, cherry-pick, open/merge a PR, or write to `development` or `main` without explicit separate authorization.


---

## Data Export authorization lock-order and delivery revalidation — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD before this checkpoint update: `440b0725c8ae9236fa8758f70101492d5c960614`.
- Latest observed `origin/development`: `96f0c501fe05f650dbc23b50f427153a7721f0b8`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Branch comparison: 254 commits ahead / 90 behind `development`; common base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. Branch remains intentionally diverged; no merge, rebase, cherry-pick, PR action, or protected-branch write occurred.

### Delivered

- `DataExportService::context` now checks account status and active Tenant membership first, and conditionally row-locks the account, Tenant membership, Workspace, Workspace membership, branch memberships and organization branch rows whenever invoked inside a transaction.
- Export creation retains an early authorization preflight, then resolves the actor and effective permission again under locks inside the write transaction before idempotency checks, export-row insertion, queue dispatch and audit creation.
- The create transaction also repeats bundle permissions and the requested branch's active state/scope before writing. The Data Exchange context retains the actor-first order already used by Operations, Integrations and Cheque transactions: User → Tenant membership → Workspace → Workspace membership → branch scope → export row. Workspace lifecycle and some authorization services still lock Workspace first; the repository therefore has two established lock-order families, and cross-family deadlock testing remains required.
- `apiStatus` now revalidates and locks effective identity/permissions and the export row in one transaction before returning metadata.
- `download` now revalidates and locks effective identity/permissions, branch-scope snapshot and export row in one transaction before checking the private file path and recording the download audit.
- The export Worker now uses the same locked context during lease heartbeats and finalization; it stops if the account, Tenant/Workspace membership, permission or branch scope is no longer valid.
- Existing Import source review confirmed that its write context and user-attributed worker writes already use transaction-level account, Tenant, Workspace and membership locks.

### Regression coverage added

- `DataExchangeWorkflowTest::test_export_creation_rechecks_account_after_preflight_before_insert` disables the actor immediately after the preflight account read and verifies that the transactional recheck rejects the request before inserting an export or dispatching the Job.
- Existing Data Exchange tests already cover inactive Workspace membership at download, loss of branch access after export completion, and account disablement during Worker generation.
- The new test and existing related tests have not been executed.

### Files changed in this slice

- `app/Services/DataExchange/DataExportService.php`
- `tests/Feature/DataExchange/DataExchangeWorkflowTest.php`
- This checkpoint.
- `docs/security/identity-route-permission-matrix.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

No migration or new route was required.

### Validation and limitations

- The modified service and test sources were fetched again from the active feature branch after updates.
- No PHP interpreter, Composer/PHPUnit, MySQL/SQLite runtime, Pint, PHPStan, frontend build, browser/accessibility check, security scanner or local `php artisan route:list` was available through this GitHub-only session. No test is claimed as passed.
- The export download controller returns a private, no-store BinaryFileResponse after the authorization transaction commits. As with any streamed file response, the database locks cover authorization and path selection, not the entire subsequent HTTP byte stream; a membership revocation after the controller has returned cannot retroactively cancel an already-started response.

### Remaining work

1. Continue the remaining direct-service and account-data review, including verifying that every interactive user mutation is actor-bound and that worker/callback paths remain system-owned.
2. Reconcile all route and middleware entries against the runtime local `php artisan route:list` output; source inventory alone is not the runtime route audit.
3. Execute the consolidated identity, role, ownership-transfer, membership lifecycle, Workspace archive, account deletion/anonymization, Tenant isolation, export/import concurrency, migration, static-analysis, frontend, accessibility and security checks; record exact outcomes and resolve failures.

### Next exact action

Continue reviewing the remaining user-attributed services and route authorization edges. Stay on `feature/lenya-identity-access-governance-v2`; do not synchronize, rebase, merge, cherry-pick, create/merge a PR, or write to `development` or `main` without separate explicit authorization.


---

## Tenant member resolver and Workspace context-switch hardening — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD before this checkpoint update: `12d8de511fe2d7eccf89cd8dbdf18bc82a41cb3c`.
- Latest observed `origin/development`: `96f0c501fe05f650dbc23b50f427153a7721f0b8`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Branch comparison: 263 commits ahead / 90 behind `development`; merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. Protected branches remain untouched; no merge, rebase, cherry-pick or PR operation occurred.

### Delivered

- Corrected a structural class-boundary defect in `ManageTenantMembers.php`: `hasActiveOwnerAccess` had been placed after the class closing brace. It is now a private method inside `ManageTenantMembers`, keeping the owner-access resolver callable by `members()`.
- `SwitchCurrentWorkspace::execute` now performs the entire account and membership authorization check inside a transaction:
  - locks and reloads the persisted account; disabled/missing account is rejected;
  - resolves the workspace's Tenant and locks the actor's active Tenant membership;
  - rechecks that the Workspace is not archived;
  - locks and verifies the active Workspace membership;
  - only after the transaction succeeds does it change session scope.
- Cross-Tenant Workspace switches now regenerate the session identifier, matching the Tenant-switch behavior.
- The Workspace row itself is deliberately not write-locked during context switching. Its active/archive state is checked in the transaction and `SetCurrentWorkspace` revalidates active/non-archived membership on every subsequent request; avoiding the extra Workspace lock reduces lock-order inversions with archive and ownership flows.
- Added `WorkspaceSwitchTest::test_workspace_switch_revalidates_membership_after_account_lock`, which revokes the pivot during the account-read boundary and verifies the switch is rejected before changing session scope.

### Files changed in this slice

- `app/Services/Tenancy/ManageTenantMembers.php`
- `app/Services/Workspaces/SwitchCurrentWorkspace.php`
- `tests/Feature/Workspaces/WorkspaceSwitchTest.php`
- This checkpoint.
- `docs/security/identity-route-permission-matrix.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Validation

- Re-fetched the changed service and test files after the commits; the Tenant owner helper is now inside its class, and the Workspace-switch regression test is present.
- The new regression test and all existing Tenant/Workspace lifecycle tests remain unexecuted. No PHP syntax lint, PHPUnit, concurrency, migration, Pint, PHPStan, frontend build, route-list or security-scan pass is claimed.

### Remaining work

1. Continue auditing direct account/workspace service entry points and any remaining mismatch between Tenant membership state and Workspace visibility.
2. Reconcile the permission matrix against runtime local `php artisan route:list` output.
3. Run the consolidated authorization, account lifecycle, Tenant/Workspace membership, invitation, ownership-transfer, archive/restore, Data Exchange concurrency, migration, static-analysis, frontend, accessibility and security suites; capture exact results.

### Next exact action

Continue the remaining service and route authorization audit on `feature/lenya-identity-access-governance-v2` only. Do not rebase, merge, cherry-pick, create/merge a PR, or write to `development` or `main` without separate explicit permission.


---

## Public API idempotency authorization before token locking — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD before this documentation update: `fcf8dd9a545af181232ee94658603b37314d7bc3`.
- Latest observed `origin/development`: `96f0c501fe05f650dbc23b50f427153a7721f0b8`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison: 284 commits ahead / 90 behind `development`; common base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No protected-branch writes or synchronization operations occurred.

### Delivered

- Added `SharedOperationsService::lockApiPartyWriteContext`, which requires an existing transaction and revalidates/locks the API actor's active account, Tenant membership, Workspace membership, current role, permission and effective branch scope via the same party-write context.
- Added `LoyaltyService::lockApiEnrollmentContext` with the equivalent transaction and effective permission checks for loyalty enrollment.
- `PublicApiController::storeParty` and `enrollLoyaltyMember` now call their respective preauthorization helper before row-locking the API token and any idempotency key. The subsequent token check still rejects revoked/expired tokens, and the write remains atomic with the idempotency response.
- This aligns both idempotent API writers with `ApiTokenService::revoke`'s actor-first ordering and removes their previous direct token-first inversion.
- The repository still contains two broader lock-order families: actor-first services (Operations, Integrations, Cheque, Data Exchange, Storage) and Workspace-first lifecycle/role paths. No universal ordering is claimed; MySQL cross-family contention and deadlock/retry testing remains mandatory.

### Regression coverage added

- `PublicApiTokenAccessTest::test_idempotent_party_creation_rechecks_membership_after_token_authentication` uses a query listener to deactivate the Workspace membership immediately after the API-token authentication middleware reads it. The controller must then reject the stale request before writing a party or an idempotency record.
- This test, together with the existing party idempotency replay/conflict tests, API disabled-account tests, Data Export account-disable race test, Workspace-switch membership race test, disabled Product Feedback test, and disabled Webhook actor test, is present but has not been executed.

### Files changed in this continuation

- `app/Services/Operations/SharedOperationsService.php`
- `app/Services/Loyalty/LoyaltyService.php`
- `app/Http/Controllers/Api/V1/PublicApiController.php`
- `tests/Feature/Integrations/PublicApiTokenAccessTest.php`
- This checkpoint.
- `docs/security/identity-route-permission-matrix.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

No database migration or route declaration was added.

### Validation

- Re-fetched the helper methods, API controller callsites and new regression test from the feature branch. The helpers contain valid single-backslash fully-qualified `LogicException` references and are invoked before the API token row lock in their respective controller methods.
- No PHP syntax check, PHPUnit, MySQL/SQLite concurrency test, Pint, PHPStan, runtime route-list, frontend build, accessibility review or security scan has been run. No passing result is claimed.

### Remaining work

1. Continue service-level audit of personal-account data, Workspace lifecycle, role mutation, financial and integration entry points; inspect every user-attributed write and verify tenant/permission isolation.
2. Complete the route inventory against local `php artisan route:list`; the GitHub source review does not establish the runtime route list.
3. At final stage run the full identity/access, custom roles, Entitlement, ownership-transfer, invitations, membership lifecycle, Workspace archive/restore, account deletion/anonymization, API token, SMS/Webhook, Import/Export race, MySQL deadlock/retry, migration, static, frontend, accessibility and security suites. Record exact outputs and remediate failures.

### Next exact action

Continue the direct-service and controller audit, especially financial/Payroll and account data retention boundaries. Remain exclusively on `feature/lenya-identity-access-governance-v2`; do not rebase, merge, cherry-pick, open/merge a PR, or write to `development` or `main` without separate explicit authorization.


---

## Non-destructive account deletion request workflow — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD before this documentation update: `6a153fac2454d34c6ad77618754bf6af4edd5787`.
- Latest observed `origin/development`: `96f0c501fe05f650dbc23b50f427153a7721f0b8`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison: 297 commits ahead / 90 behind `development`; merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. Branch intentionally remains independent.

### Delivered

- Added `account_deletion_requests` migration and `AccountDeletionRequest` model with opaque public UUID, owner relation, request status, fixed reason code, request/withdrawal/review/completion timestamps and reviewer reference.
- Added authenticated, current-password-confirmed `POST /settings/profile/deletion-request` with account row lock, disabled-account recheck, existing direct-deletion eligibility check, and idempotent pending-request behavior.
- Added owner-bound `DELETE /settings/profile/deletion-request/{publicId}` with UUID route constraint, owner scoping, row lock and explicit `withdrawn` status.
- Profile page now reports any pending request and the UI allows submitting or withdrawing it. Translations were added for Persian, English, Chinese, French and Russian.
- Pending requests do not disable the account, revoke sessions or memberships, delete data, or trigger a background task. The existing physical deletion guard remains unchanged.
- Added `docs/ACCOUNT_DATA_RETENTION_POLICY.md` to distinguish personal account data, shared Tenant/Workspace data and audit evidence, and to prohibit unreviewed automatic deletion/anonymization.

### Regression coverage added

- Profile page exposes the pending request status.
- Linked-account owners can submit a current-password-confirmed deletion request.
- Duplicate submissions are idempotent while a request is pending.
- The requester can withdraw their own pending request.
- These four feature tests have been added but remain unexecuted.

### Files changed

- `database/migrations/2026_12_22_020000_create_account_deletion_requests_table.php`
- `app/Models/AccountDeletionRequest.php`
- `app/Http/Controllers/Settings/ProfileController.php`
- `routes/settings.php`
- `resources/js/pages/settings/profile.tsx`
- `resources/js/components/delete-user.tsx`
- `resources/js/lib/locale.ts`
- `tests/Feature/Settings/ProfileUpdateTest.php`
- `docs/ACCOUNT_DATA_RETENTION_POLICY.md`
- This checkpoint.
- `docs/security/identity-route-permission-matrix.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Important limitation

- Administrative review/decision UI and an approval gate are now implemented. Approval never performs deletion; the user must still re-authenticate and submit self-service deletion, and the data-relationship guard is rerun under lock. Record-specific anonymization remains unimplemented.
- No jurisdiction-specific retention periods are set. Shared business records must not be removed with the account, and no anonymization/purge task is enabled.

### Validation

- Re-fetched the migration, model, controller, routes, page, component, locale dictionary and tests from the feature branch.
- No migration, PHP lint, PHPUnit, TypeScript check, frontend build, local route listing, browser/accessibility review or security scan was run. No passing result is claimed.

### Next exact action

Continue account-data retention and remaining identity/access audit without introducing automatic deletion or anonymization. Remain on `feature/lenya-identity-access-governance-v2`; no merge, rebase, cherry-pick, PR merge or protected-branch write is authorized.


---

## Administrative deletion review and self-service approval gate — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD before this checkpoint update: `b3b7771502a21aa059f140edf0795a18d0945df4`.
- Latest observed `origin/development`: `ab0e77f4e99a687d7934d9340a4ad93df43833bc`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison: 326 commits ahead / 103 behind `development`; common base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No merge, rebase, cherry-pick, PR merge or protected-branch write occurred.

### Delivered

- Added a platform-admin review controller and UI at `/admin/identity/deletion-requests`, registered under `auth`, `EnsureGrowthPlatformAdmin` and `throttle:growth-admin`.
- Added an Admin Dashboard shortcut to the review queue.
- Admin review revalidates and row-locks the enabled allowlisted administrator inside the transaction, then locks the subject account and request. Approval is refused while any current account-deletion blocker remains.
- Review decisions are persisted with reviewer, timestamp and fixed decision code; a `GrowthAuditLog` event is written in the same transaction.
- Approved requests remain visible to the owner. If there is an open request in `pending_review` or `needs_resolution`, the physical deletion endpoint refuses to proceed until a reviewer marks it `approved_for_deletion`.
- Approval does not delete or disable anything. The account owner must still submit the existing current-password-confirmed self-service deletion request, and the endpoint rechecks all ownership/membership blockers under lock immediately before removal.
- If blockers reappear after approval, the self-service deletion endpoint still refuses. The approved request remains reviewable so an administrator can move it back to `needs_resolution`.
- The deletion-request foreign key to the subject account now uses nullable `nullOnDelete`, preserving the decision record after an account is physically deleted. Reviewer references also null on reviewer deletion.
- Direct account deletion remains blocked for unresolved Tenant/Workspace/Branch membership history and Tenant ownership/creation references, matching the prior application guard.
- Updated `docs/ACCOUNT_DATA_RETENTION_POLICY.md` with the implemented decision lifecycle and the remaining no-anonymization/no-automatic-purge boundary.

### Regression coverage added

- Platform allowlisted admin can review a request; the review is durably audited and does not itself disable or delete the subject account.
- Approval is rejected while Tenant/Workspace relationship history remains.
- Ordinary and disabled allowlisted users cannot access the admin review queue.
- Pending requests block direct physical deletion even if current relationship checks otherwise become eligible.
- An approved request allows only the user's own password-confirmed deletion when the current eligibility check passes; the review record remains with `user_id = null`.
- These tests are source-added only and have not been executed.

### Files changed in this continuation

- `app/Models/AccountDeletionRequest.php`
- `app/Services/Identity/AccountDeletionEligibility.php`
- `app/Http/Controllers/Settings/ProfileController.php`
- `app/Http/Controllers/PlatformAdmin/AccountDeletionRequestController.php`
- `database/migrations/2026_12_22_020000_create_account_deletion_requests_table.php`
- `routes/growth.php`
- `resources/js/components/delete-user.tsx`
- `resources/js/pages/settings/profile.tsx`
- `resources/js/pages/admin/identity/deletion-requests/index.tsx`
- `resources/js/pages/admin/dashboard.tsx`
- `resources/js/lib/locale.ts`
- `tests/Feature/Settings/ProfileUpdateTest.php`
- `tests/Feature/PlatformAdmin/AccountDeletionRequestReviewTest.php`
- `docs/ACCOUNT_DATA_RETENTION_POLICY.md`
- This checkpoint.
- `docs/security/identity-route-permission-matrix.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Remaining

1. Record-specific anonymization remains unimplemented; no anonymization or purge task is enabled. It requires a separately approved data-retention design and explicit authorization for irreversible behavior.
2. The runtime `php artisan route:list` reconciliation remains pending local execution.
3. Run the consolidated backend, authorization, migration, concurrency/deadlock, TypeScript, frontend build, accessibility and security validation stage; record actual outputs and fix failures.

### Validation status

- Re-fetched the current controller, model, migration, admin route, dashboard shortcut, profile page, component, locale strings, retention policy and new tests from the feature branch.
- Static source inspection only. No PHP syntax lint, migration run, PHPUnit, TypeScript check, frontend build, browser/accessibility review, local route-list or security scan has been executed. No passing result is claimed.


---

## Deletion decision lifecycle hardening — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD before this checkpoint update: `706351590f7238907a189d9d4fa614be5837b982`.
- Latest observed `origin/development`: `a50956cdab1f863565b49ed3437b8df97d8f3d15`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Branch comparison: 346 commits ahead / 115 behind `development`; merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No protected-branch write, merge, rebase, cherry-pick or PR operation occurred.

### Delivered

- Account-deletion blockers now explicitly include disabled accounts. An allowlisted administrator cannot approve a deletion for a disabled subject, and the review queue explains that blocker.
- Request states `pending_review`, `needs_resolution`, `approved_for_deletion` and `rejected` remain visible to the account owner and in the review queue.
- All four non-completed states gate direct deletion unless the latest request is approved. Rejected requests cannot be withdrawn by the requester; only an administrator can reopen them to `needs_resolution` or change the review decision.
- Withdrawal remains available for pending, needs-resolution and approved requests.
- After the user confirms self-service deletion with the current password, an approved request is marked `completed` in the same transaction before account removal. The nullable user foreign key preserves the completion/review row with `user_id = null`.
- The profile UI hides the physical-delete action while a request is pending, needs resolution or rejected; it only reveals it for an approved request and a currently eligible account. Server-side checks remain authoritative.
- The admin review page recognizes rejected state and disabled-account blockers.

### Regression coverage added

- Added `ProfileUpdateTest::test_rejected_account_deletion_request_remains_visible_and_blocks_direct_deletion`.
- Added `AccountDeletionRequestReviewTest::test_admin_cannot_approve_deletion_for_a_disabled_account`.
- The approved self-service deletion test now asserts the retained request is `completed`, has `completed_at`, and survives with a null subject FK.
- These tests are present in source but have not been executed.

### Updated files

- `app/Models/AccountDeletionRequest.php`
- `app/Http/Controllers/Settings/ProfileController.php`
- `app/Services/Identity/AccountDeletionEligibility.php`
- `resources/js/components/delete-user.tsx`
- `resources/js/pages/settings/profile.tsx`
- `resources/js/pages/admin/identity/deletion-requests/index.tsx`
- `resources/js/lib/locale.ts`
- `tests/Feature/Settings/ProfileUpdateTest.php`
- `tests/Feature/PlatformAdmin/AccountDeletionRequestReviewTest.php`
- This checkpoint.
- `docs/security/identity-route-permission-matrix.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/ACCOUNT_DATA_RETENTION_POLICY.md`

### Validation status

- Changed source files were fetched again from the feature branch and inspected for the new state handling and regression test declarations.
- No PHP syntax lint, migration run, PHPUnit, MySQL concurrency/deadlock test, TypeScript check, frontend build, runtime `php artisan route:list`, browser/accessibility review or security scan has been run. No passing result is claimed.
- The mission remains incomplete: further route/service audit, runtime route reconciliation and consolidated final verification remain.

### Next exact action

Continue the remaining identity/access source audit; then perform consolidated local validation and record exact command output. Keep work only on `feature/lenya-identity-access-governance-v2`; do not merge, rebase, cherry-pick or write to `development` or `main`.


---

## Rejected-request reopen and owner withdrawal policy — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD before this checkpoint update: `46c1b320ce16d3fd6a202785a96b607737004d05`.
- Observed `origin/development`: `07293e6627cf90f207c569b90cca96a5247e3721`; observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison: 351 ahead / 119 behind; merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No protected branch was changed and no merge/rebase/cherry-pick/PR operation occurred.

### Delivered

- Added explicit `withdrawableStatuses()`: owners may withdraw pending, needs-resolution or approved requests, but not administratively rejected requests.
- Rejected requests remain visible to the owner and admin queue, remain in the deletion gate, and can only be reopened/revised by an active allowlisted platform administrator.
- Added admin UI status label and localized owner-facing rejected-state copy in Persian, English, Chinese, French and Russian. Physical deletion remains hidden unless the account is eligible and the request is approved (or no review request exists).
- Added regression coverage for rejected-request direct-delete bypass, owner withdrawal rejection, and admin reopening a rejected request.

### Files updated

- `app/Models/AccountDeletionRequest.php`
- `app/Http/Controllers/Settings/ProfileController.php`
- `resources/js/components/delete-user.tsx`
- `resources/js/pages/settings/profile.tsx`
- `resources/js/pages/admin/identity/deletion-requests/index.tsx`
- `resources/js/lib/locale.ts`
- `tests/Feature/Settings/ProfileUpdateTest.php`
- `tests/Feature/PlatformAdmin/AccountDeletionRequestReviewTest.php`
- This checkpoint and security matrix.

### Validation

- Source files and declarations were re-fetched after updates. New tests are unexecuted. No PHP lint, migration run, PHPUnit, MySQL deadlock/concurrency suite, TypeScript check, frontend build, local route-list, accessibility review or security scan was run; no pass is claimed.

### Remaining

- Continue the broader custom-role, permission-delegation, Tenant isolation and route/service audit.
- Run the consolidated test/migration/static/build/security/accessibility stage in the local environment when available, and record exact outputs.
- Record-specific anonymization remains disabled pending an approved retention design. No deletion or anonymization is run automatically.

### Next exact action

Continue auditing custom role delegation and permission resolver boundaries on `feature/lenya-identity-access-governance-v2` only; do not merge, rebase, cherry-pick, create/merge a PR, or write to protected branches without explicit permission.


---

## Final deletion-state regression additions — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`; feature HEAD before this update: `2001def8df299ee8de1bd84c32e65dac4ada9be8`.
- Observed `development`: `209df631f035b173b1df52c473597b470c57fa8e`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison: 354 ahead / 122 behind; merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No protected branch writes or integration operations occurred.
- Rejected requests are now not owner-withdrawable; the owner receives a stable not-found response for withdrawal, while the administrator review queue can reopen the decision to `needs_resolution`.
- Added source-level regression tests for owner withdrawal rejection and administrator reopening of a rejected request. Existing regression coverage also covers rejected direct-delete bypass, disabled-subject approval rejection, approved completion persistence and profile state presentation.
- Source was re-fetched after these edits. The added tests remain unexecuted. No syntax, migration, runtime, static-analysis, build, accessibility or security pass is claimed.
- Continue the custom-role delegation and effective-permission audit. Runtime route reconciliation and the consolidated final validation phase remain outstanding.


---

## Custom-role delegation ceiling and CI syntax remediation — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD at checkpoint: `8e8b17e53c364fcd3726d0197f71f1a862e633f8`.
- Latest observed `origin/development`: `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Branch comparison: 362 commits ahead / 151 behind `development`; common base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No merge, rebase, cherry-pick, PR action or protected-branch write occurred.

### Delivered

- `ManageWorkspaceRoles` now applies a permission-delegation ceiling inside the create, update and copy transactions. A built-in Workspace admin may grant only permissions its own built-in role can exercise; owner remains the top of the curated custom-role catalog.
- The service resolves the actor's persisted role after `WorkspaceAuthorization::assertCanManage` and uses the same workspace-scoped permission resolver to reject any requested permission outside that role's grants.
- Added a Unit regression ensuring every permission in the custom-role catalog remains within the built-in admin grant set. This is a fail-closed tripwire if a future catalog permission is introduced without an explicit admin grant.
- Added a Feature regression proving that an admin can create a custom role while a manager without `members.manage` cannot call the service to create one.
- Corrected two test-source parse errors discovered by CI:
  - `WebhookDeliveryQueueTest.php`: malformed doubled namespace on the Mockery call.
  - `IntelligenceAnalyticsConsentTest.php`: malformed doubled namespace on the Platform Intelligence service call.
- Re-fetched all directly edited security/identity feature tests after correction; no remaining doubled namespace patterns or empty method declarations were found in that reviewed set.

### Validation and CI observations

- Latest observed `security-audit` run for this feature branch failed at Composer audit. The locked dependencies include:
  - `laravel/fortify v1.44.0`, affected by advisory `PKSA-z1cq-bhzt-f8td` (login-throttle bypass; patched range begins at `1.45.0`).
  - `league/commonmark v2.10.11`, affected by advisory `PKSA-pfdn-kcbw-n4m7` (Markdown parser memory-exhaustion bypass; patched range begins at `2.11.1`).
- Composer also reports three abandoned packages: `dragon-code/contracts`, `dragon-code/support`, and `laravel-lang/native-currency-names`.
- The latest observed `tests` and `operations-mysql` runs were still in progress when this checkpoint was written. The preceding CI attempt had failed during PHPUnit suite loading because of the two malformed test namespaces; it did not reach the test assertions. The namespace corrections are in the current feature HEAD, but a passing result is not claimed.
- The MySQL workflow had completed the new account-deletion migration and its rollback/reapply cycle successfully in that earlier attempt, but PHPUnit then stopped at suite loading. No application test or concurrency pass is claimed.
- Composer is unavailable in the current editing environment. `composer.lock` was not manually edited: a dependency update must be generated with Composer and validated against the full graph rather than guessed from package versions.
- No local PHP lint, Pint, PHPStan, TypeScript, frontend build, route-list, browser/accessibility check or security scan has been run.

### Remaining work

1. Regenerate the Composer lockfile with Composer so Fortify and CommonMark resolve to patched versions; then rerun Composer audit and review the three abandoned dependencies.
2. Check the latest SQLite/MySQL workflow results after the syntax fixes and repair any subsequent test failures.
3. Continue the broader route/service permission audit and reconcile it against the local runtime `php artisan route:list`.
4. Run and record the consolidated backend, migration, MySQL concurrency/deadlock, static-analysis, frontend, accessibility and security validation.

### Next exact action

Continue the custom-role and route audit on `feature/lenya-identity-access-governance-v2` only. Keep `development` and `main` untouched; do not merge, rebase, cherry-pick or create/merge a PR without separate explicit authorization.


---

## Procurement action/read permission dependency — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`; feature HEAD before this checkpoint update: `75adf3c28a568505bd687ffaba2f010336e18995`.
- Latest observed `development`: `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison: 367 ahead / 151 behind; merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No branch integration or protected-branch write occurred.
- `WorkspacePermissionCatalog::normalize` now adds `procurement.view` whenever a custom role contains `procurement.request`, `procurement.approve` or `procurement.evaluate`. The procurement service gates each operation independently; this guarantees the actor can also see the request/evaluation context required by the action.
- Added `WorkspacePermissionTest::test_procurement_action_permissions_also_grant_read_visibility` for all three action keys.
- Source review confirmed built-in admin includes all procurement keys, so the catalog/admin delegation-ceiling regression remains consistent. Manager and member roles retain only their existing built-in procurement grants.
- The latest `security-audit` run still fails because Composer audit reports the locked Fortify v1.44.0 and CommonMark v2.10.11 advisories. The latest SQLite and MySQL workflow jobs were still in progress at the time of this update; no test pass is claimed.
- The two PHPUnit suite-loader syntax issues found in earlier runs have been corrected. The most recent workflows include these corrections, but their final outcomes are pending.
- Next: check the latest SQLite/MySQL job results, then finish the route/service permission audit and consolidate final validation. Do not merge, rebase, cherry-pick or modify `development`/`main`.


---

## API token revocation serialization across writes — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD at checkpoint: `feb27c68f86d1f1661062ed531a7cec8e38409f8`.
- Latest observed `origin/development`: `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Branch comparison: 381 commits ahead / 151 behind `development`; merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No merge, rebase, cherry-pick, PR action or protected-branch write occurred.

### Delivered

- Added `ApiTokenService::lockMutationIdentity`, a transaction-only identity lock entry point that re-reads the enabled account, active Tenant membership, non-archived Workspace, and active Workspace membership using the same actor-first order as token revocation.
- Added `EnsureApiTokenActiveForMutation` middleware. On a token-backed write it acquires identity locks first, then locks the exact token row and rechecks token ownership, revocation, expiry and the current persisted route scope before the controller runs. The token lock remains held throughout the controller/service transaction, serializing concurrent revocation against the mutation.
- Attached the middleware to all 12 ordinary token-backed write routes: party create/update/status, product create/update/status, Loyalty enrollment/status, Import create/confirm/mapping, and Export create.
- Existing idempotent Party and Loyalty controller transactions keep their own actor/token/idempotency locks as defense in depth.
- Webhook writes require a separate service-level guard because endpoint creation and activation perform DNS policy resolution. `WebhookService::lockApiTokenForMutation` now rechecks token owner, tenant/workspace binding, active state, expiry and `webhooks:manage` while the service transaction is open. It is invoked once by endpoint create, disable, enable, secret rotation and manual retry. The API controller passes the authenticated token record ID; browser/session calls continue to use their existing account/membership authorization without an API token.
- The token guard is not attached around the Webhook DNS preflight, so no database token/identity lock is held during DNS work. The service revalidates account/membership and then locks the token before the endpoint/delivery row.

### Regression coverage added or adjusted

- Updated the membership-revocation race expectation for the new mutation guard: stale requests now fail as unauthenticated (401) before reaching the controller, with no Party or idempotency record.
- Added `PublicApiTokenAccessTest::test_party_status_mutation_rejects_token_revoked_after_initial_authentication`. It revokes the token immediately after the initial authentication lookup and verifies the status write is rejected and the Party remains active.
- Added `WebhookDeliveryQueueTest::test_api_webhook_creation_rejects_a_token_revoked_during_url_resolution`. The URL resolver revokes the token between the service preflight and the write transaction; the Endpoint is not persisted.
- Re-fetched the changed PHP and test files and checked for doubled namespace separators, incomplete method declarations, duplicate Webhook token-guard calls and route coverage. No remaining source-shape issue was found in this reviewed slice.

### Files changed in this slice

- `app/Services/Integrations/ApiTokenService.php`
- `app/Http/Middleware/EnsureApiTokenActiveForMutation.php` (new)
- `routes/api.php`
- `app/Services/Integrations/WebhookService.php`
- `app/Http/Controllers/Api/V1/PublicWebhookController.php`
- `tests/Feature/Integrations/PublicApiTokenAccessTest.php`
- `tests/Feature/Integrations/WebhookDeliveryQueueTest.php`
- This checkpoint.
- `docs/security/identity-route-permission-matrix.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### CI and validation status

- Current CI for feature HEAD `feb27c68f86d1f1661062ed531a7cec8e38409f8`:
  - `security-audit` run `50961765864`, job `157325652342`: failed at `Audit Composer dependencies`.
  - `tests` run `50961765865`, `quality` job `157326637998`: in progress at checkpoint time.
  - `operations-mysql` run `50961765869`, `mysql` job `157325712037`: in progress at checkpoint time.
- The security failure is still the same two locked dependency advisories: Fortify `v1.44.0` (`PKSA-z1cq-bhzt-f8td`, patched from `1.45.0`) and CommonMark `v2.10.11` (`PKSA-pfdn-kcbw-n4m7`, patched from `2.11.1`). Composer also reports abandoned `dragon-code/contracts`, `dragon-code/support`, and `laravel-lang/native-currency-names`.
- Composer is unavailable in the current editing environment. `composer.lock` was not manually edited; a valid dependency update still needs Composer and a full graph resolution.
- The PHP test suite and MySQL migration/concurrency jobs are not complete yet. No test, migration, build, static-analysis or security pass is claimed.
- Runtime `php artisan route:list` reconciliation still requires the local application environment.

### Remaining work

1. Check the latest SQLite and MySQL job completion/results after this commit.
2. Regenerate and validate the dependency lockfile using Composer; then rerun Composer audit.
3. Continue remaining service/route review, reconcile the runtime route list locally, and complete the consolidated test, deadlock/concurrency, static-analysis, frontend, accessibility and security stage.

### Next exact action

Continue the direct-service and route audit on `feature/lenya-identity-access-governance-v2` only. Keep `development` and `main` untouched; no merge, rebase, cherry-pick or PR merge without explicit separate authorization.


---

## Workspace role assignment and invitation delegation ceiling — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD at checkpoint: `c91df271d3c181d234074658930f12d91fea0660`.
- Latest observed `origin/development`: `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Branch comparison: 392 commits ahead / 151 behind `development`; common base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No merge, rebase, cherry-pick, PR action or protected-branch write occurred.

### Delivered

- `WorkspacePermission::permissionsFor` now accepts an optional explicit Tenant ID for custom-role resolution. This prevents service methods from relying on ambient current-Tenant context when the Tenant has already been passed explicitly.
- `ManageWorkspaceMembers::add` and `update` now enforce the actor's own built-in permission ceiling before assigning or reactivating a custom role. Owner retains the curated custom-role ceiling; an admin cannot grant more than the admin role itself has.
- Custom role rows are selected with `lockForUpdate` before reading their grants for member assignment. This serializes concurrent role editing/deletion with the membership write; a stale permission snapshot cannot be used to assign a role while its definition changes.
- Deactivation and downgrade of an existing high-permission membership remain possible without requiring the actor to retain those same elevated grants; permission ceilings are applied when the role changes or an inactive membership is reactivated.
- `CreateWorkspaceInvitation` now applies the same inviter-to-role permission ceiling inside the invitation transaction. It also locks the custom role row before reading its effective permissions, covering both new invitations and resend flows that call this service.
- The current Tenant ID is passed into the custom-role permission resolver explicitly for both current and target roles.

### Regression coverage added

- `WorkspaceRolesTest::test_admin_cannot_assign_or_reactivate_a_custom_role_exceeding_its_own_grants` simulates a legacy/custom permission catalog where a stored role exceeds the admin grant set. It verifies both add and reactivation are rejected and membership remains unchanged.
- `WorkspaceMembershipLifecycleTest::test_admin_cannot_invite_a_member_with_a_custom_role_exceeding_own_grants` simulates the same legacy role during invitation creation and verifies no invitation is persisted.
- Both tests are present in source but unexecuted; latest GitHub test and MySQL jobs are still running.

### Files changed in this slice

- `app/Support/Workspaces/WorkspacePermission.php`
- `app/Services/Workspaces/ManageWorkspaceMembers.php`
- `app/Services/Invitations/CreateWorkspaceInvitation.php`
- `tests/Feature/Workspaces/WorkspaceRolesTest.php`
- `tests/Feature/Workspaces/WorkspaceMembershipLifecycleTest.php`
- This checkpoint.
- `docs/security/identity-route-permission-matrix.md`
- `docs/DEVELOPMENT_CHECKPOINT.md`

### Validation status

- Re-fetched the modified PHP services and tests after writes; checked namespace separators, incomplete methods, invitation helper placement and the new race/delegation test declarations.
- Current CI for feature HEAD `c91df271d3c181d234074658930f12d91fea0660`:
  - `tests` run `50963301076`: in progress.
  - `operations-mysql` run `50963301215`: in progress.
  - `security-audit` run `50963301084`: in progress.
- Earlier Composer audit for the preceding feature HEAD failed on locked Fortify `v1.44.0` and CommonMark `v2.10.11` advisories, plus three abandoned packages. Composer remains unavailable in the current editing environment, and `composer.lock` has not been manually edited.
- No passing test/migration/build/static-analysis/accessibility/security result is claimed. Local runtime `php artisan route:list` reconciliation remains pending.

### Remaining work

1. Check the latest test and MySQL CI outcomes and repair any confirmed failures.
2. Resolve the Composer vulnerability audit using a real Composer-generated lockfile update.
3. Finish direct-service and runtime route reconciliation, then perform the consolidated backend, concurrency/deadlock, static, frontend, accessibility and security validation.

### Next exact action

Continue the account, membership and invitation route/service audit on `feature/lenya-identity-access-governance-v2` only. Keep `development` and `main` untouched; no merge, rebase, cherry-pick or PR merge without separate explicit authorization.


---

## CI parse failure remediation — invitation delegation regression — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD before checkpoint update: `a9cdb81760799f1ac15a83b0d420e00a507dbf18`.
- Latest observed `origin/development`: `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison: 396 ahead / 151 behind `development`; merge base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No branch integration or protected-branch write occurred.

### CI finding and correction

- The completed SQLite and MySQL workflows for feature commit `c91df271d3c181d234074658930f12d91fea0660` both stopped before test execution because PHPUnit could not load `tests/Feature/Workspaces/WorkspaceMembershipLifecycleTest.php`.
- Exact diagnostic from both CI logs: `syntax error, unexpected token "\\"`, file line 218. The new invitation-delegation test contained doubled leading namespace separators on the `Str::uuid()` and caught `AuthorizationException` references.
- Corrected both references to valid single-leading fully-qualified PHP names in commit `a9cdb81760799f1ac15a83b0d420e00a507dbf18`.
- Re-fetched the five affected files (Workspace membership lifecycle test, Workspace roles test, ManageWorkspaceMembers, CreateWorkspaceInvitation and WorkspacePermission) and checked for doubled namespace sequences and incomplete method declarations. None were found in that reviewed set.

### Current validation

- New CI for feature HEAD `a9cdb81760799f1ac15a83b0d420e00a507dbf18`:
  - `tests` run `50963817611`: in progress.
  - `operations-mysql` run `50963817567`: queued.
  - `security-audit` run `50963817561`: in progress.
- The earlier failed SQLite/MySQL runs did not execute PHPUnit assertions; migration/boot preparation ran before the parse error, but no application test pass is claimed.
- Composer audit remains a known separate blocker from the earlier run: Fortify `v1.44.0` and CommonMark `v2.10.11` advisories, plus abandoned packages. Composer is unavailable locally; the lockfile has not been manually edited.
- No local PHP lint, Pint, PHPStan, TypeScript, frontend build, browser/accessibility review or runtime route-list reconciliation has been performed.

### Remaining

1. Read the latest SQLite, MySQL and security job results when complete; fix any real assertion or runtime failures exposed after PHPUnit discovery.
2. Resolve vulnerable dependencies through a Composer-generated lockfile update on an environment with Composer; rerun the security audit.
3. Continue route/service review and complete the consolidated backend, migration, concurrency, static, frontend and accessibility validation.

### Next exact action

Continue on `feature/lenya-identity-access-governance-v2` only. Do not merge, rebase, cherry-pick, create/merge a PR or write to `development` or `main`.


---

## Invitation ownership boundary and locked custom-role grant resolution — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD before this checkpoint update: `487fc94b3cf07f8b720e1d3166751a0691114369`.
- Latest observed `origin/development`: `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Branch comparison: 413 commits ahead / 151 behind; merge base 86aa3762671f5a6b6a9c64f0f5db4cb92c188773. No merge, rebase, cherry-pick, PR action or protected-branch write occurred.

### Delivered

- `CreateWorkspaceInvitation` explicitly rejects the built-in `owner` role. Ownership transfer remains a separate flow that requires current-password confirmation and the dedicated ownership-transfer protocol.
- `AcceptWorkspaceInvitation` independently rejects owner-role invitations, including legacy rows that may have been created before the issuance guard.
- Acceptance now locks and revalidates the original inviter's persisted User record, active Tenant membership and active Workspace membership. Disabled, deleted, suspended or no-longer-authorized inviters cannot use an old pending invitation to grant access.
- The inviter must still be a current Workspace owner or admin. A current admin cannot invite another admin, and any custom role is rechecked against the inviter's current effective built-in grants at acceptance.
- Custom-role permissions used for delegation are now read directly from the same row selected with `lockForUpdate`. A new `WorkspacePermission::permissionsFromLockedCustomRole` helper filters stored JSON against the assignable catalog. This avoids a second non-locking read that could observe an older repeatable-read snapshot after the role row was locked.
- Applied locked-row grant resolution consistently to member add/reactivation, invitation issuance and invitation acceptance.
- Updated all three legacy elevated-role delegation regressions to mock the locked-record resolver rather than the regular custom-role lookup.

### Regression coverage added

- New tests reject direct invitation issuance of the `owner` role.
- New tests reject acceptance of a legacy owner-role invitation.
- New tests reject acceptance after the original inviter account is disabled.
- New tests simulate a legacy custom role whose grants exceed the inviter's current admin ceiling and verify acceptance creates neither Tenant nor Workspace membership.
- Added a Unit test proving that permissions resolved from a locked custom-role row are filtered to the curated assignable catalog.
- These tests are source-added only; no assertion result is claimed yet.

### Files changed in this continuation

- `app/Support/Workspaces/WorkspacePermission.php`
- `app/Services/Workspaces/ManageWorkspaceMembers.php`
- `app/Services/Invitations/CreateWorkspaceInvitation.php`
- `app/Services/Invitations/AcceptWorkspaceInvitation.php`
- `tests/Feature/Workspaces/WorkspaceRolesTest.php`
- `tests/Feature/Workspaces/WorkspaceMembershipLifecycleTest.php`
- `tests/Feature/Invitations/WorkspaceInvitationTest.php`
- `tests/Unit/Workspaces/WorkspacePermissionTest.php`
- This checkpoint, the security route matrix and the development checkpoint.

### Validation status

- Re-fetched all modified services and tests. The reviewed set has no doubled namespace separators or incomplete method declarations; each new Mockery reference has exactly one leading namespace separator.
- Current CI for feature HEAD `487fc94b3cf07f8b720e1d3166751a0691114369`:
  - `tests` run `50965403918`, `quality` job `157338392589`: in progress.
  - `operations-mysql` run `50965404032`, `mysql` job `157337846228`: in progress.
  - `security-audit` run `50965403938`, job `157337713595`: failed at Composer dependency audit.
- Security audit still reports Fortify `v1.44.0` (`PKSA-z1cq-bhzt-f8td`, patched from `1.45.0`) and CommonMark `v2.10.11` (`PKSA-pfdn-kcbw-n4m7`, patched from `2.11.1`), plus three abandoned packages. Composer is unavailable in the current editing environment; `composer.lock` has not been manually modified.
- No PHPUnit, MySQL concurrency, PHP lint, Pint, PHPStan, TypeScript, frontend build, runtime route-list, browser/accessibility or full security pass is claimed.

### Remaining

1. Inspect the active PHPUnit and MySQL job results; repair any assertion/runtime failures found after suite discovery.
2. Resolve the Composer dependency audit using a real Composer-generated lockfile update.
3. Continue direct-service and route audit; reconcile the local runtime route list and complete consolidated tests, deadlock/concurrency, static, frontend, accessibility and security checks.

### Next exact action

Continue exclusively on `feature/lenya-identity-access-governance-v2`. Keep `development` and `main` untouched; no merge, rebase, cherry-pick, PR creation or PR merge is authorized.


---

## Invitation acceptance and ownership-transfer membership revalidation — 2026-12-22

- Active branch: `feature/lenya-identity-access-governance-v2`.
- Feature HEAD before this checkpoint update: `4d19cc57ed1db873bfe7af63c3435254850216fb`.
- Observed `origin/development`: `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`.
- Observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Comparison remains 419 commits ahead / 151 behind `development`; common base `86aa3762671f5a6b6a9c64f0f5db4cb92c188773`. No merge, rebase, cherry-pick, PR action or protected-branch write occurred.

### Delivered

- Workspace invitation issuance rejects `owner` as an assignable role; a Workspace ownership transfer cannot be initiated by creating an invitation.
- Invitation acceptance independently blocks legacy owner-role invitations.
- Acceptance rechecks the original inviter under row locks: active User account, active Tenant membership and active Workspace membership. The inviter must still be a current Workspace owner/admin; a current admin cannot issue/grant admin role; custom-role grants are rechecked against the inviter's current permission ceiling.
- Custom-role grants for membership changes and invitation issue/accept are read directly from the role row locked with `lockForUpdate`, through `WorkspacePermission::permissionsFromLockedCustomRole`. This prevents the role-permission comparison from using a stale repeatable-read snapshot after locking.
- Workspace ownership transfer now row-locks the new owner's active Tenant membership before creating a pending transfer. An inactive/suspended Tenant member cannot become owner even when the Workspace membership itself is still active.
- The existing transfer-acceptance path already locks both parties' active Tenant memberships before changing owner roles; no change to the dedicated password-confirmed ownership-transfer protocol was made.

### Regression coverage added

- Invitation tests cover owner-role issuance denial, legacy owner-role acceptance denial, disabled original inviter rejection, and an elevated legacy custom role that exceeds the inviter's current admin permission ceiling.
- A Unit test checks that permissions resolved from a locked custom-role row are filtered through the curated assignable catalog.
- Workspace ownership transfer test covers a target who has active Workspace membership but inactive Tenant membership; no transfer row or owner-role change is allowed.
- Corrected the added transfer test's FQCNs after source review. No doubled namespace sequence or incomplete method declaration remains in the reviewed changed test set.
- These tests have not yet completed in CI; no test pass is claimed.

### Files changed in this continuation

- `app/Support/Workspaces/WorkspacePermission.php`
- `app/Services/Workspaces/ManageWorkspaceMembers.php`
- `app/Services/Invitations/CreateWorkspaceInvitation.php`
- `app/Services/Invitations/AcceptWorkspaceInvitation.php`
- `app/Services/Workspaces/TransferWorkspaceOwnership.php`
- `tests/Feature/Workspaces/WorkspaceRolesTest.php`
- `tests/Feature/Workspaces/WorkspaceMembershipLifecycleTest.php`
- `tests/Feature/Invitations/WorkspaceInvitationTest.php`
- `tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php`
- `tests/Unit/Workspaces/WorkspacePermissionTest.php`
- This checkpoint, the permission matrix and the development checkpoint.

### Validation status

- Source files were re-fetched after updates. The reviewed service/test set contains no doubled FQCN namespace separators or incomplete method declarations.
- Current CI for feature HEAD `4d19cc57ed1db873bfe7af63c3435254850216fb`:
  - `tests` run `50966301849`: pending.
  - `operations-mysql` run `50966301847`, MySQL job `157340682105`: in progress.
  - `security-audit` run `50966301782`, job `157340657435`: failed at Composer dependency audit.
- The Composer failure remains the two known advisories: Fortify `v1.44.0` (patched from `1.45.0`) and CommonMark `v2.10.11` (patched from `2.11.1`), with three abandoned packages also reported. Composer is unavailable in this editing environment; `composer.lock` has not been manually changed.
- MySQL migration setup has previously completed successfully; the full Laravel suite and current MySQL job have not yet completed. No PHPUnit, concurrency, syntax, static, frontend, accessibility or security pass is claimed.

### Remaining

1. Inspect the current SQLite/MySQL completion and any subsequent test failures.
2. Resolve the Composer audit with a real Composer-generated lockfile update.
3. Finish route/service reconciliation and run the consolidated runtime, concurrency/deadlock, static, frontend, accessibility and security validation.

### Next exact action

Continue only on `feature/lenya-identity-access-governance-v2`. Keep `development` and `main` untouched; do not merge, rebase, cherry-pick, create/merge a PR or otherwise integrate this branch without explicit authorization.
