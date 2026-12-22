# Identity, Access and Workspace Governance — Development Checkpoint

## Repository and branch

- Repository: moeinmehrabanstarboy/lenya-ci-public
- Active branch: feature/lenya-identity-access-governance-v3
- Branch created from origin/development at: a50956cdab1f863565b49ed3437b8df97d8f3d15
- Latest development head observed during this session: 0695ba2acd047aedb877741fb5e5adfa94d985a3
- Latest development-vs-main check: development was 3,726 commits ahead and 0 behind main at the observed refs; no main changes were made in this mission.
- Latest implementation/documentation commit before this checkpoint file: 3e68525ef625f68366815d04806e5cd3c5802083 (shared development checkpoint update).
- Latest feature-specific document commit: 66394ed38ac46515f15a69ca4dcbfa60dbb14e50.
- Feature branch compare against current development at last inspection: 26 commits ahead / 14 behind; common ancestor remains a50956cdab1f863565b49ed3437b8df97d8f3d15.
- No merge, rebase, cherry-pick, force-push, PR merge, or update to main/development/other feature branches occurred. No automatic branch synchronization was attempted.

## Completed in this branch

### 1. Existing architecture retained

- Reused the existing WorkspacePermission, WorkspacePermissionCatalog, WorkspaceAuthorization, tenant context, and entitlement services rather than creating a parallel RBAC system.
- Existing tenant-scoped custom role resolution was preserved: custom role permissions resolve only for the active Tenant and exact Workspace and are filtered through the assignable permission catalogue.
- Existing invitation, membership, Workspace ownership transfer, Workspace archive/restore and account identity flows were extended rather than replaced.

### 2. Custom role administration

- Added backend update and copy methods to ManageWorkspaceRoles.
- Added controller actions and PATCH update / POST copy routes.
- Added UI edit/copy states, cancellation/reset handling, usage counts, and disabled edit/delete controls for roles with membership or invitation history.
- Updates and copies require active owner/admin role administration and Workspace members.manage access.
- Requested grants are normalized against the catalogue and cannot exceed the actor's own effective grant set. This prevents an administrator from delegating a grant they do not hold.
- Role changes are rejected once any Workspace membership or invitation row has used the role key; copy creates a new UUID role identity to preserve prior authorization history.
- Role creation remains capped at 50 custom roles per Workspace and duplicate names are rejected within the exact Tenant/Workspace.
- Registered workspace.role.updated and workspace.role.copied in both audit event metadata and subject-type allow-lists.
- Added feature adoption catalogue keys for role update and role copy.

### 3. Ownership transfer hardening

- Transfer requests lock both account rows in sorted user-ID order and reject disabled or unavailable accounts.
- Both sender and recipient must have active membership in the same Tenant at request time.
- Acceptance rechecks sender and recipient accounts and active Tenant memberships while locking rows.
- Acceptance also checks transfer recipient identity, transfer state, expiry, Workspace state, exact membership records, active roles and the unique-owner invariant.
- A pending transfer is cancelled and audited if the account or Tenant membership becomes ineligible before acceptance.
- Added three focused feature tests for suspended target membership at request time, disabled recipient before acceptance, and suspended recipient Tenant membership before acceptance.

### 4. Account deletion request and review lifecycle

- Added AccountDeletionRequest model and a branch-unique migration: database/migrations/2026_12_22_020001_create_identity_account_deletion_requests_table.php.
- Added AccountDeletionEligibility to centralize blockers: disabled account, any Tenant membership history, any Workspace membership history, any branch membership history, and Tenant creator/personal-owner references.
- Added password-confirmed request creation and request withdrawal scoped to the authenticated user; pending requests do not suspend the account or delete business data.
- Direct deletion now rechecks disabled state, current review state, and relationship blockers under a user-row lock.
- A platform administrator can review a bounded set of requests, classify decisions, and write GrowthAuditLog records. The controller rechecks that the reviewer remains a configured enabled administrator while holding the transaction.
- Approval is refused while any relationship blocker remains. The final physical deletion remains a separate password-confirmed action by the account owner, with server-side eligibility rechecked.
- EnsureGrowthPlatformAdmin now rejects disabled platform-administrator accounts.
- Added Persian profile UI states for requesting, viewing, and withdrawing a review request, plus a platform-admin review screen.
- Added four focused account deletion tests for request-without-data-loss, withdrawal, review and audit behavior / blocked approval, and disabled platform-admin denial.

### 5. Documentation

- Added docs/ACCOUNT_DATA_RETENTION_POLICY.md. It makes no unverified jurisdiction-specific legal claim and explicitly states that automatic anonymization/purging is not implemented.
- Added docs/security/identity-route-permission-matrix.md. It is source-level and intentionally identifies outstanding generated-route/API/Policy verification instead of claiming exhaustive coverage.
- Appended a feature-branch-specific entry to docs/DEVELOPMENT_CHECKPOINT.md. This is a commit on this feature branch only; development's actual branch ref was not changed.

## Files changed

Application / backend:
- app/Services/Workspaces/ManageWorkspaceRoles.php
- app/Http/Controllers/Workspaces/WorkspaceMembersController.php
- app/Support/PlatformIntelligence/PlatformFeatureCatalog.php
- app/Services/Audit/RecordAuditEvent.php
- app/Services/Workspaces/TransferWorkspaceOwnership.php
- app/Services/Workspaces/RespondToWorkspaceOwnershipTransfer.php
- app/Http/Controllers/Settings/ProfileController.php
- app/Http/Controllers/PlatformAdmin/AccountDeletionRequestController.php (new)
- app/Http/Middleware/EnsureGrowthPlatformAdmin.php
- app/Models/AccountDeletionRequest.php (new)
- app/Services/Identity/AccountDeletionEligibility.php (new)
- database/migrations/2026_12_22_020001_create_identity_account_deletion_requests_table.php (new)

Frontend / routing:
- resources/js/pages/workspaces/members/index.tsx
- resources/js/components/delete-user.tsx
- resources/js/pages/settings/profile.tsx
- resources/js/pages/admin/identity/deletion-requests/index.tsx (new)
- routes/web.php
- routes/settings.php
- routes/growth.php

Tests / docs:
- tests/Feature/Workspaces/WorkspaceRolesTest.php
- tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php
- tests/Feature/Settings/AccountDeletionRequestTest.php (new)
- docs/ACCOUNT_DATA_RETENTION_POLICY.md (new)
- docs/security/identity-route-permission-matrix.md (new)
- docs/DEVELOPMENT_CHECKPOINT.md

Migration notes:
- An initial filename that collided with a pre-existing v2-branch migration was removed on v3 only and replaced with the unique 2026_12_22_020001 filename. No migration has been run against a database in this session.

## Partially complete / remaining

- Generate an actual route registry using php artisan route:list and reconcile every web, API, nested route file and dynamic route with the route-permission matrix.
- Audit all Controller, Policy, Gate, Middleware and Action entry points for missing backend authorization and object-level Tenant/Workspace scoping.
- Add/complete API authentication, authorization, tenant-isolation and cross-workspace ID substitution tests after route coverage is known.
- Audit entitlement precedence separately from role permission checks across all paid modules and limits; this work reused the existing entitlement gate but did not claim a whole-platform compatibility audit.
- Audit custom permission catalogue limits. Arbitrary workspace-authored permission definitions have not been added; current custom roles remain limited to catalogue-defined assignable permissions.
- Finish a complete lifecycle audit for invites (expired/resent/revoked/accepted), suspended/removed/reactivated memberships, multi-Workspace accounts, and account-level suspension behavior.
- Complete Workspace close/archive/recovery and financial-history policy verification; existing archive/restore was not replaced, and no irreversible closure or data purge was added.
- Define approved legal/business retention requirements before any anonymization or purge implementation. Current historical-membership blockers can keep an account ineligible even after an active membership is resolved; do not weaken this check without a reviewed referential-integrity and retention design.
- Review lock ordering and concurrency behavior across every identity mutation, not only the ownership-transfer paths changed here.
- Generate a complete permission-to-route/controller matrix and verify that Frontend-hidden actions are also blocked by Backend.
- Run the consolidated final verification suite and record every result below.

## Tests and verification status

Added, not yet executed:
- WorkspaceRolesTest: 3 tests for unused role update/copy/audit, used-role immutability and copy, and exact Workspace isolation.
- WorkspaceOwnershipTransferTest: 3 tests for suspended/disabled recipient account and Tenant membership conditions.
- AccountDeletionRequestTest: 4 tests for request without data loss, request withdrawal, platform-admin review/audit and blocked approval, and disabled platform-admin denial.

Not run in this session:
- PHPUnit/Pest tests, full Feature/Unit/Integration suites.
- Route:list or generated route-permission coverage.
- Migration up/down or migration status.
- Static analysis, formatter, lint, TypeScript checks, frontend build.
- Browser, mobile, accessibility or manual security regression.
- Tenant isolation and plan/entitlement integration suite.

GitHub Actions observation:
- The test and security-audit runs observed for commit 8ed8b813060ebf081c9b886c9cdc83af3b7fd546 were both completed with conclusion cancelled.
- This does not constitute a pass or a failure result for the later branch commits. CI for the later head was not verified at the time of this checkpoint.

## Migration and API inventory

- Migration added: 2026_12_22_020001_create_identity_account_deletion_requests_table.php.
- Added settings routes: profile.deletion-request.store and profile.deletion-request.destroy.
- Added platform routes: admin.identity.deletion-requests.index and admin.identity.deletion-requests.update.
- Added role routes: workspaces.roles.update and workspaces.roles.copy.
- Existing role store/destroy routes retained; duplicate declarations discovered in the previous file were deduplicated without removing endpoint behavior.
- Updated ownership transfer services; no public API endpoint was removed or renamed.

## Next exact action

Continue with the source audit of all API routes and service/controller authorization, then complete Workspace closure and membership lifecycle review. Add only the missing defensive implementation and focused tests. Keep tests/large audits deferred until implementation coverage is complete, then execute the full verification suite once and update both checkpoint documents with actual results. Do not merge or rebase this branch; present it for local review only when ready.


---

## Continuation update — 2026-12-22 (latest verified feature head)

### Git state

- Active branch remains `feature/lenya-identity-access-governance-v3`.
- Latest verified feature HEAD: `89ed053883f6783aed45238e250f2d134b2282d3`.
- Branch is `60 commits ahead / 33 commits behind` latest `development` at the time of this check; common ancestor remains `a50956cdab1f863565b49ed3437b8df97d8f3d15`.
- `development` is `3,745 commits ahead / 0 behind` `main` at the same observation. This branch made no changes to either ref.
- No merge, rebase, cherry-pick, PR merge, force push, or cross-branch write occurred.
- The last observed remote branch head matches the commit listed above; it is not ahead/behind its own remote.

### Additional security coverage completed

- API token authentication now rejects disabled token owners and inactive Tenant memberships.
- Invitation acceptance now rejects disabled accounts and inactive Tenant membership, and rechecks the account/email under a lock before Workspace membership activation. An inactive Tenant membership cannot be reactivated implicitly by invitation acceptance.
- Invitation creation rejects disabled existing accounts.
- Adding/promoting/reactivating Workspace members and creating invitations enforce a delegation ceiling: the actor cannot confer effective permissions that exceed the actor's own permission set.
- AI workflow authorization now requires enabled account, active Tenant membership, active Workspace membership, non-archived Workspace and `workspace.view`; AI tool availability also hides tools in archived Workspaces.
- Personal Finance entitlement now requires active personal Tenant owner membership.
- Shared business Financial Account authorization now requires active Tenant membership in addition to account-enabled and active Workspace membership checks.
- Workspace restore now requires an enabled actor with active Tenant-owner membership before locking/restoring the Workspace.
- Route/permission matrix expanded to include Tenant lifecycle, invitations, Workspace lifecycle, API tokens, AI workflows and integration boundaries.

### Added tests in this branch

There are 24 focused Feature tests added across:
- `WorkspaceRolesTest` (5)
- `WorkspaceOwnershipTransferTest` (3)
- `AccountDeletionRequestTest` (4)
- `PublicApiTokenAccessTest` (2)
- `WorkspaceInvitationTest` (3)
- `WorkspaceArchiveLifecycleTest` (2)
- `WorkflowSequenceLifecycleTest` (3)
- `EntitlementTest` (1)
- `FinancialAccountTest` (1)

None has been executed locally in this session. They are not represented as passing.

### CI status at latest observed commit

For `89ed053883f6783aed45238e250f2d134b2282d3`:
- GitHub Actions `security-audit`: completed successfully.
- GitHub Actions `tests`: pending with no jobs yet.
- GitHub Actions `operations-mysql`: MySQL job in progress.
- No final test or MySQL result is available yet. These jobs must be checked again before reporting final readiness.

### Explicit remaining work / readiness gate

- The final source review of Data Import, Data Export, Webhook, Finance and Operations identified active account, Tenant and Workspace checks in the core contexts. Continue checking queued job ownership/revalidation and every public endpoint.
- Route-to-permission matrix remains source-level, not generated or exhaustive. `php artisan route:list`, API/Policy inventory, dynamic route coverage and full tenant-isolation suite have not been run.
- Static analysis, formatting/lint, TypeScript, frontend build, migrations up/down and browser/accessibility tests remain unrun.
- Historical Tenant/Workspace/branch references still block physical account deletion by design; no shared data purge, account anonymization, or irreversible deletion was added.
- Latest exact next action: inspect DataExport/DataImport/Webhook background-job context and current scope revalidation; then reconcile all remaining authz helpers and check the above three CI runs again. Only after development is complete, run one consolidated final verification and record the exact outcomes here.
- Do not merge, rebase, cherry-pick or otherwise integrate this branch without Moein's separate explicit authorization.
