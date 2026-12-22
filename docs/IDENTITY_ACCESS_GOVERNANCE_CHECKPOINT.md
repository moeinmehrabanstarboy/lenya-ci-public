# Identity & Access Governance Checkpoint

- Updated: 2026-12-22
- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Dedicated remote branch: `feature/lenya-identity-access-governance-v4`
- Current branch HEAD before this checkpoint commit: `09367ff58be57fe40cda0a3d25b21ae9ce75af4e`
- Branch creation base: `32dc5504b592f7bfc612dd1c12dbb10764efa5c0` (the `origin/development` HEAD verified at branch creation)
- Latest observed `origin/development`: `e564c49cd182e989bc5c375e46274393b00bc59b`
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`
- Comparison against the creation base: 13 commits ahead, 0 behind.
- Comparison against the latest observed development: diverged; branch is 13 commits ahead and 24 commits behind, merge base remains `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`.
- `main` was not modified. No merge, rebase, cherry-pick, PR merge, force-push or branch deletion was performed.
- Remote state: branch commit was pushed through the GitHub API using non-force ref updates. No local working tree/checkout was available in this session; local Git status is therefore not asserted.

## Completed in this development slice

1. Reused the existing `WorkspacePermission`, `WorkspacePermissionCatalog` and `WorkspaceAuthorization` implementation rather than introducing a parallel RBAC system.
2. Added custom Workspace role update and copy operations. Both stay scoped by Tenant + Workspace + role key, enforce Owner/Admin authority and reject permission grants outside the actor's current effective grants.
3. Allowed assigned custom roles to update their display name and permission list while keeping Tenant ID, Workspace ID and role key immutable with a database trigger. Role update/copy operations record audit events; update audit metadata includes the before/after permission keys.
4. Removed duplicate existing role routes and added:
   - `PUT /workspaces/{workspace}/roles/{roleKey}`
   - `POST /workspaces/{workspace}/roles/{roleKey}/copy`
   The existing Workspace members UI now supports edit and copy actions.
5. Hardened invitation creation and acceptance against disabled accounts and inactive Tenant membership. Acceptance locks and rechecks the account and Tenant membership before enabling Workspace membership.
6. Hardened ownership transfer request/acceptance by locking both accounts and Tenant membership rows, requiring both accounts and Tenant memberships to remain active, and cancelling a pending transfer safely if the sender or recipient becomes ineligible.
7. Hardened archived Workspace restoration to require an enabled account and active Tenant membership in addition to the existing owner and entitlement checks. Existing archive/restore and retention behavior was reused; no data purge was introduced.
8. Added a safe account deletion request lifecycle:
   - Physical deletion remains limited to accounts with no Tenant, Workspace or Branch membership history and no Tenant ownership/creator references.
   - Linked accounts receive a cancellable review request instead of being deleted or disabled.
   - Platform-admin review is protected by the existing platform-admin allowlist and account-active Web middleware.
   - Approval means manual processing only; it does not automatically delete, anonymize or deactivate the account.
9. Added the platform-admin deletion review screen, dashboard shortcut and admin sidebar navigation item. User-facing deletion copy is aligned in Persian, English, Chinese, French and Russian.
10. Added engineering documentation:
    - `docs/ACCOUNT_DATA_RETENTION_POLICY.md`
    - `docs/security/identity-route-permission-matrix.md`

## Files changed on this branch relative to the creation base

- `app/Http/Controllers/PlatformAdmin/AccountDeletionRequestController.php`
- `app/Http/Controllers/Settings/ProfileController.php`
- `app/Http/Controllers/Workspaces/WorkspaceMembersController.php`
- `app/Models/AccountDeletionRequest.php`
- `app/Models/User.php`
- `app/Services/Identity/CancelAccountDeletionRequest.php`
- `app/Services/Identity/RequestAccountDeletion.php`
- `app/Services/Identity/ReviewAccountDeletionRequest.php`
- `app/Services/Invitations/AcceptWorkspaceInvitation.php`
- `app/Services/Invitations/CreateWorkspaceInvitation.php`
- `app/Services/Workspaces/ManageWorkspaceRoles.php`
- `app/Services/Workspaces/RespondToWorkspaceOwnershipTransfer.php`
- `app/Services/Workspaces/RestoreBusinessWorkspace.php`
- `app/Services/Workspaces/TransferWorkspaceOwnership.php`
- `database/migrations/2026_12_22_120001_allow_scoped_workspace_role_updates.php`
- `database/migrations/2026_12_22_120002_create_account_deletion_requests_table.php`
- `docs/ACCOUNT_DATA_RETENTION_POLICY.md`
- `docs/security/identity-route-permission-matrix.md`
- `resources/js/components/app-sidebar.tsx`
- `resources/js/components/delete-user.tsx`
- `resources/js/lib/locale.ts`
- `resources/js/pages/admin/account-deletion-requests/index.tsx`
- `resources/js/pages/admin/dashboard.tsx`
- `resources/js/pages/settings/profile.tsx`
- `resources/js/pages/workspaces/members/index.tsx`
- `routes/growth.php`
- `routes/settings.php`
- `routes/web.php`
- `tests/Feature/Invitations/WorkspaceInvitationTest.php`
- `tests/Feature/Settings/AccountDeletionRequestTest.php`
- `tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php`
- `tests/Feature/Workspaces/WorkspaceRolesTest.php`

## Migration, route, model and service inventory

- New migrations:
  - `2026_12_22_120001_allow_scoped_workspace_role_updates.php`
  - `2026_12_22_120002_create_account_deletion_requests_table.php`
- New model: `AccountDeletionRequest`; `User` now exposes the request relationship.
- New services: `RequestAccountDeletion`, `CancelAccountDeletionRequest`, `ReviewAccountDeletionRequest`.
- New admin controller: `AccountDeletionRequestController`.
- New review routes: `GET/PATCH /admin/account-deletion-requests...`.
- New self-service cancellation route: `POST /settings/profile/deletion-request/cancel`.
- Existing Tenant/Workspace membership services and Workspace archive/restore implementation were retained; only invitation, ownership and restore eligibility gaps identified in the review were changed.

## Tests added; execution status

- Added custom-role update/copy coverage in `WorkspaceRolesTest`.
- Added account deletion eligibility, linked-account review, cancellation and admin-review coverage in `AccountDeletionRequestTest`.
- Added disabled-account invitation/acceptance and inactive-Tenant-membership invitation coverage in `WorkspaceInvitationTest`.
- Added disabled ownership-recipient coverage in `WorkspaceOwnershipTransferTest`.
- **No tests have been executed in this development slice.** Unit, Feature, Integration, Tenant isolation, entitlement, migration, route coverage, static analysis, formatter, frontend typecheck/build and browser verification are all pending the final verification stage. Do not report these as passing until run and results are recorded.
- No local migration execution, `php artisan route:list`, local PHP/Pint/PHPStan, TypeScript check, Oxfmt or build was available in this remote-only session.

## Architecture notes and known limitations

- Custom roles are Workspace-specific and resolved by the existing exact Tenant + Workspace + role-key lookup. The assignable permission vocabulary is the existing fixed catalog. Arbitrary new permission names are not accepted: a permission without corresponding Backend authorization checks would be misleading and unsafe.
- Permission resolution currently queries the database directly; there is no role-permission cache in this implementation. Cache invalidation is therefore not applicable. Do not add a cache without a measured need and a Tenant/Workspace-versioned invalidation strategy.
- Role permission and plan entitlement remain independent controls. Existing `WorkspaceAuthorization` and `EntitlementService` continue to enforce them; no entitlement bypass was introduced.
- The route matrix is an identity-focused source inventory, not yet a dynamically generated complete inventory of every route in the application. Runtime `route:list` comparison and review of all nested module routes remain required in final verification.
- Automated account anonymization/erasure for linked accounts is deliberately not implemented. There is no approved record-category retention schedule or jurisdiction-specific legal policy in the repository. Manual approval is not deletion approval; product/legal owners must define a verified, field-specific deprovisioning policy before irreversible actions.
- Cross-Tenant ownership transfer and automated disposition of a personal Workspace remain outside this slice and are not claimed complete.
- The branch is intentionally not synchronized with the newer `development` commits. Because development has diverged by 24 commits at the time of this checkpoint, do not merge/rebase/cherry-pick without Moein's explicit instruction.

## Exact next actions

1. Continue source review of remaining Tenant and Workspace lifecycle routes and ensure the identity route matrix matches their actual route names and middleware.
2. Review migration portability and account-deletion request UI/API contracts.
3. Finish the remaining safe implementation and test additions without running the full suite prematurely.
4. Only after implementation is complete, run the consolidated test, route coverage, migration, static-analysis, formatting, build and regression checks; record actual results here.
5. Commit and push only to `feature/lenya-identity-access-governance-v4`. Deliver the branch for local review. Do not merge it.


### Driver-specific migration note

Migration 120001 restores assigned-role update/delete guards on MySQL and MariaDB and keeps SQLite's equivalent guard. Migration 120005 creates/recreates role membership/invitation integrity triggers on both `mysql` and `mariadb` driver names, covering Laravel installations that report a MariaDB PDO server through the `mysql` connection driver. Trigger drops in migrations 120001 and 120004 are guarded by supported driver checks so SQLite/MySQL/MariaDB migrations do not issue vendor-specific DROP TRIGGER syntax on PostgreSQL or SQL Server. Those latter drivers still need dedicated database-trigger implementations before equivalent DB-level enforcement is claimed.


---

## Identity & Access Governance update — 2026-12-22 (latest remote sync)

- Dedicated branch: `feature/lenya-identity-access-governance-v4`.
- Latest code HEAD before this checkpoint update: `5af38e8d991272457c6c1e396624ede716f8e4c7`.
- Latest observed `origin/development`: `13091597307330980a73b576587b353831e427a6`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d` (left untouched).
- Comparison to current development: `diverged`, feature ahead 36, behind 72; merge base `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`.
- Branch was deliberately not merged, rebased, cherry-picked or synchronized with another branch. No force push.
- The checkpoint update itself is committed to this feature branch immediately after the recorded code HEAD above. No local working tree is available in this remote-only session; do not claim a clean local Git status.

### Additional completed work since the prior checkpoint

- Fixed the ownership-acceptance guard condition in `RespondToWorkspaceOwnershipTransfer`; acceptance still rechecks the transfer recipient, sender, both account states, and Tenant membership under lock.
- Added explicit Tenant ID support to `WorkspacePermission::permissionsFor` and used it on role-delegation paths to avoid resolving a custom role using a stale CurrentTenant context.
- Added `assertCanDelegateRole` and wired it into Workspace member add/update and invitation creation. A manager can no longer assign a role containing permissions they do not hold.
- Added test coverage for permission delegation and explicit Tenant-scoped permission resolution. Reserved permissions such as `members.manage` and `workspace.manage` remain unavailable to custom roles by design.
- Custom role editing uses an atomic version replacement when the role has memberships or invitations: dependents move to a new role key in the same transaction, rather than mutating the permissions of an assigned role. Database guards reject direct changes to an assigned permission payload and reject deletion while references remain.
- Added DB role-key integrity triggers for MySQL/MariaDB role membership and invitation insert/update, while preserving the original guard behavior on rollback.
- Added a persistent append-only account-deletion request event timeline. MySQL/MariaDB and SQLite guards allow only the actor-FK nullification needed by account deletion; other event fields are immutable. PostgreSQL/SQL Server vendor-specific trigger equivalents are not implemented and are not claimed.
- Fixed the MySQL foreign-key name length issue in the deletion-event migration. A previous CI MySQL 8.4 migration attempt passed after the FK constraint was shortened; this does not imply the latest HEAD full suite is green.

### Current implementation boundary

- Existing RBAC Resolver, permission catalog, WorkspaceAuthorization and EntitlementService remain the source of truth; no parallel RBAC framework or permission cache was introduced.
- Plan entitlements and role permissions remain independent gates.
- Account deletion is physical only for accounts with no retained Tenant/Workspace/Branch membership or Tenant ownership/creator references. Linked accounts receive cancellable review requests; admin approval is manual-review authorization only and does not erase, anonymize or deactivate the account.
- Workspace closure continues to use archive/restore; no permanent purge is performed. Retention and legal retention schedules remain explicit product/legal decisions.
- Cross-Tenant ownership transfer and automated disposition of personal Workspace data are not implemented.

### Test and verification status at recorded HEAD

- New/updated tests exist in `WorkspaceRolesTest`, `WorkspaceOwnershipTransferTest`, `WorkspaceInvitationTest`, `TenantMembershipLifecycleTest` and `AccountDeletionRequestTest`.
- CI status for this exact code HEAD when checkpointing:
- security-audit: completed / success (run 51171226248)
- operations-mysql: in_progress (run 51171226279)
- tests: in_progress (run 51171226163)
- No local test command was run in this session. Earlier CI runs on older commits are historical evidence only and must not be reported as validation of the current HEAD.
- Final consolidated PHPUnit, migration up/down, route-list coverage, static analysis, formatter, TypeScript/typecheck/build, Tenant isolation, entitlement and regression checks remain required unless a new run for the final HEAD reports them completed.

### Remaining work / next exact steps

1. Verify the current CI runs for the final branch HEAD; inspect failed job logs, fix failures and repeat until the final code HEAD has a complete successful run.
2. Review deletion-request eligibility, history retention and frontend status rendering one final time; test active, rejected and cancelled states.
3. Run/inspect dynamic route inventory and authorization coverage; reconcile every identity route and relevant API route against backend middleware/service/policy checks.
4. Review Workspace closure, membership and ownership transition edge cases, including last-owner behavior and races.
5. Update this checkpoint with actual final test results and outstanding limitations, then commit/push only this branch.
6. Deliver the branch URL for local review. Do not merge it into `development` or `main` without Moein's separate explicit permission.


### Follow-up implementation — 2026-12-22

- Updated legacy profile deletion feature tests to assert the new review-request contract for linked accounts instead of the superseded validation-error/blocked behavior.
- Added regression coverage for rejected requests: closed requests disappear from the active request state and a later new request can be submitted without modifying shared data.
- Fixed AI request identity test setup to set the Tenant context before creating Tenant-scoped Workspace models.
- Made Tenant membership audit test assertions order-independent while still checking exact before/after status values.
- Hardened Tenant-member suspension lock ordering: lock Tenant, tenant Workspaces, candidate owner User rows, Tenant membership rows and Workspace owner memberships in a consistent order. Ownership transfer and suspension now serialize around Workspace locks, and suspension remains forbidden if it would leave any Workspace without another eligible active owner.
- Added a positive Tenant suspension test covering a Workspace owner when another eligible owner remains; Workspace membership history remains active while Tenant access is suspended.
- CI for the most recent prior code HEAD (21ade2a9dcb4c107754495e5f23e6e98aeed61dc) was queued; this later code HEAD (bd08413f03912580a843f21796c9f89da0fe85cc) has fresh tests, MySQL and security workflows queued at checkpoint time. No test result is claimed yet.
