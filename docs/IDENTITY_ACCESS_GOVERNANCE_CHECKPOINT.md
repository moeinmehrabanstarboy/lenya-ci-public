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
