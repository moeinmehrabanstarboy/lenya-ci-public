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

 
### Checkpoint refresh — 2026-12-22, branch HEAD 555fa10db66b98a8e9c7bb272d1503431ecec590

- Active branch: `feature/lenya-identity-access-governance-v4`; last code commit: `555fa10db66b98a8e9c7bb272d1503431ecec590`.
- Branch source baseline: `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`.
- Current `origin/development` observed: `cab273f5710d954be0c2368115066faba1be21c3`; current `origin/main` observed: `0339f608ea3055254128e7008210a1311838a14d`.
- Branch has 53 commits ahead of its source baseline. Development has advanced independently (111 commits beyond the common baseline); the branch is intentionally not rebased, merged, cherry-picked or synchronized. Main and development were not changed by this mission.
- Remote branch updates are ordinary fast-forward commits; no force push was used.

#### Additional completed implementation
- Custom permission resolution accepts explicit Tenant scope and returns no grants for unknown or mismatched role keys. Role delegation checks actor grants in that exact Tenant + Workspace scope.
- System role labels are reserved against custom-role naming; custom-role permission payloads are normalized and sorted before persistence.
- Assigned custom roles are versioned on edit: active memberships and invitations move atomically to a new role key rather than mutating a referenced role in place.
- Exact before/after permission snapshots are stored in `workspace_role_history`. Generic audit metadata stores bounded counts and SHA-256 fingerprints. Append-only UPDATE/DELETE guards exist for MySQL/MariaDB and SQLite; Workspace deletion is restricted while role history is retained.
- Workspace member UI displays up to 20 version-history entries only to built-in owner/admin roles. Members with only `members.view` receive an empty history payload. The panel text is localized for fa/en/zh/fr/ru.
- Tenant membership suspension now locks affected Tenant/workspace/user/membership records in a deterministic order, preserves Workspace membership history, and refuses to suspend a member who is the last eligible active owner of any Workspace. Restore does not rewrite Workspace membership history.
- Invitation creation rechecks and locks existing account and Tenant membership state before creating an invitation. Disabled accounts and inactive Tenant members are refused.
- Account-deletion review service independently checks the platform-admin allowlist, not only the route middleware.
- Account deletion remains non-destructive for linked accounts: a cancellable review request is created; approval is manual-processing authorization and does not auto-delete, deactivate or anonymize an account. Physical deletion is limited to accounts without retained Tenant/Workspace/Branch membership or Tenant ownership/creator references.
- The profile deletion UI clears successful form state and displays the request reference and timestamp. Account deletion event evidence and role-history evidence remain append-only under supported database triggers.
- Regression tests were updated for the above behavior, including role-history access isolation.

#### Changed files / migration inventory
- Core services/controllers: `WorkspacePermission.php`, `ManageWorkspaceMembers.php`, `ManageWorkspaceRoles.php`, `ManageTenantMembers.php`, `CreateWorkspaceInvitation.php`, `AcceptWorkspaceInvitation.php`, `TransferWorkspaceOwnership.php`, `RespondToWorkspaceOwnershipTransfer.php`, `RestoreBusinessWorkspace.php`, `ProfileController.php`, `WorkspaceMembersController.php`, `ReviewAccountDeletionRequest.php`, `RequestAccountDeletion.php`, `CancelAccountDeletionRequest.php`, `AccountDeletionRequestController.php`, `RecordAuditEvent.php`.
- UI and locale: `resources/js/pages/workspaces/members/index.tsx`, `resources/js/components/delete-user.tsx`, `resources/js/lib/locale.ts`, settings profile, admin dashboard and sidebar files.
- Routes: `routes/web.php`, `routes/settings.php`, `routes/growth.php`.
- Migrations:
  - `2026_12_22_120001_allow_scoped_workspace_role_updates.php`
  - `2026_12_22_120002_create_account_deletion_requests_table.php`
  - `2026_12_22_120003_create_account_deletion_request_events_table.php`
  - `2026_12_22_120004_enforce_account_deletion_request_events_append_only.php`
  - `2026_12_22_120005_add_mariadb_workspace_role_integrity_triggers.php`
  - `2026_12_22_120006_create_workspace_role_history_table.php`
  - `2026_12_22_120007_enforce_workspace_role_history_append_only.php`
- Tests changed/added: `WorkspaceRolesTest`, `WorkspaceOwnershipTransferTest`, `WorkspaceInvitationTest`, `TenantMembershipLifecycleTest`, `AccountDeletionRequestTest`, `ProfileUpdateTest`, `IntelligenceAnalyticsConsentTest`, `PlatformIntelligenceAccessTest`, `TaxFiscalMemoryTest`, `AiRequestIdentityAccessTest`.

#### Verification status at checkpoint
- Latest exact HEAD at the time of this note: `555fa10db66b98a8e9c7bb272d1503431ecec590`.
- `security-audit`: queued/pending for this exact HEAD (run `51201626679`). The immediately preceding HEAD `caab588340cc046323e4d102f1372cda7a79b8bf` had a successful security-audit (run `51201335892`); that result is historical and not a result for this HEAD.
- `tests`: pending for this exact HEAD (run `51201626664`).
- `operations-mysql`: queued for this exact HEAD (run `51201626863`). The previous 8c HEAD MySQL run was cancelled after a later push; its incomplete output is not validation.
- Earlier complete SQLite suite at HEAD `659f3888706068f60f9a0c361f1abf1c2b42d08a` reported 1,938 tests, 23,265 assertions, 2 errors and 3 failures. The follow-up fixes for the affected preference, tenant-data export, feature usage ordering and Tax test fixture are committed after that run; a complete passing run for current HEAD is not yet available.
- No local PHPUnit, migration, TypeScript, formatter, static-analysis or route-list command was executed in this session. Do not claim them as passed.
- CI runs on older HEADs have been cancelled by subsequent pushes. Use only a completed run whose `head_sha` exactly equals the final branch HEAD.

#### Remaining work / next actions
1. Inspect all three CI workflows for exact HEAD `555fa10db66b98a8e9c7bb272d1503431ecec590`; fix any actual failure and rerun.
2. Run/inspect full Laravel route inventory and authorization coverage; the identity route matrix is source-reviewed but not yet dynamically verified using `php artisan route:list`.
3. Complete migration up/down verification and confirm new role-history triggers on MySQL 8.4 plus SQLite.
4. Complete TypeScript/typecheck/build, formatter and static analysis on the exact final HEAD.
5. Keep the documented limits explicit: PostgreSQL/SQL Server vendor trigger equivalents are not implemented; cross-Tenant Workspace ownership transfer and automated account anonymization are not implemented; Workspace closure uses archive/restore; no permanent Workspace purge is performed.
6. Update this checkpoint again with exact final test outcomes. Deliver only this feature branch for local review. Do not merge it into development or main without separate explicit permission.


### Checkpoint refresh — 2026-12-23, code HEAD ea1c874a458ca9baf74a75d5c663b3816f58a7ae

- Active feature branch: feature/lenya-identity-access-governance-v4; code HEAD verified in CI: ea1c874a458ca9baf74a75d5c663b3816f58a7ae.
- Source baseline: 32dc5504b592f7bfc612dd1c12dbb10764efa5c0. The branch is 60 commits ahead of that baseline.
- Latest observed origin/development: 1bdffe2ba645dedf63c0100cd1b362553c1ffed7 (126 commits ahead of the same baseline); latest observed origin/main: 0339f608ea3055254128e7008210a1311838a14d.
- Development has continued independently and is not synchronized into this branch. No merge, rebase or cherry-pick was performed. Main and development were not changed by this task.
- Latest ordinary branch push uses non-force fast-forward ref updates.

#### New frontend and audit completion since the previous checkpoint
- The Workspace members screen now uses formatLocaleDateTime for invitation expirations, ownership-transfer deadlines, Audit timestamps and role-history timestamps. Persian uses the Persian calendar; other supported locales use Gregorian dates and locale formatting.
- Added tests/Frontend/Workspaces/workspace-role-history.test.mjs and registered it in npm run test:frontend:contracts. It asserts:
  - role history is visible only to built-in Workspace role administrators;
  - backend props are empty for non-admin readers;
  - before/after permission snapshots and actor references are rendered;
  - fa/en/zh/fr/ru localization coverage;
  - localized date/time formatting;
  - permission labels come from the shared catalog.
- The backend history endpoint remains scoped by exact Tenant + Workspace. The controller sends history only to owner/admin roles; read-only members receive an empty list.
- Runtime route inventory for exact code HEAD ea1c874a458ca9baf74a75d5c663b3816f58a7ae was generated by CI run 51204690068 and uploaded as artifact 17607733995.
  - Total routes: 740.
  - Unresolved controller/method references: 0.
  - Identity-sensitive route sample (Tenant, Workspace, Branch, invitation, profile/privacy and account-deletion routes): 448; all 448 carry authenticated middleware.
  - Admin routes: 86; all 86 carry EnsureGrowthPlatformAdmin.
  - Workspace public API routes: 27; all 27 carry api.token and an api.scope:* middleware.
  - AI API routes: 39; all 39 carry the dedicated AiApiSessionAuth middleware.
  - SMS delivery-report route: 1; carries sms.delivery-signature.
  - api/subscription/current is registered under web middleware and uses auth + verified.
- This dynamic inventory proves route/controller resolution and the listed middleware attachment. It does not replace service-level object-scope and domain-permission tests; the matrix keeps those as separate requirements.

#### CI status for code HEAD ea1c874a458ca9baf74a75d5c663b3816f58a7ae
- security-audit: completed / success, run 51204690047.
- tests: in progress, run 51204690068; full SQLite PHPUnit, frontend contract checks, static quality, OpenAPI lint, frontend build and regression steps have not all reported a final result yet.
- operations-mysql: in progress, run 51204690017; MySQL 8.4 migrations completed / success; full Laravel suite and migration rollback/reapply remain in progress/pending.
- Earlier complete SQLite suite at code HEAD ffbea6234b3817650efe0d9e28326220e2da9ca8 completed full SQLite PHPUnit, purchase receipt integrity tests, workflow regression tests and SQLite migration rollback/reapply successfully; the overall run was later superseded before all static/frontend checks concluded. Do not treat it as final validation of ea1c.
- Earlier exact-HEAD full test on 659f3888706068f60f9a0c361f1abf1c2b42d08a had 1,938 tests, 23,265 assertions, 2 errors and 3 failures. Follow-up fixes exist after that run; that failure is historical, not a result for ea1c.
- No local PHPUnit, MySQL, TypeScript, formatter, static-analysis, or build command was run in this session. Only completed CI steps are marked as successful.
  
#### Remaining actions
1. Inspect completion of exact-HEAD runs 51204690068 and 51204690017; resolve genuine failures and rerun after each code change.
2. Confirm frontend contract suite includes the new role-history test, static/TypeScript checks and production build are successful.
3. Confirm MySQL 8.4 migration rollback/reapply and full suite completion.
4. Record final CI results for the final code HEAD and exact final branch tip.
5. Keep documented boundaries: PostgreSQL/SQL Server vendor trigger equivalents are not implemented; cross-Tenant Workspace ownership transfer is not implemented; account anonymization is not automated; Workspace closure remains archive/restore; permanent Workspace purge is disabled.
6. Deliver only this feature branch for local review. Do not merge it into development or main without Moein's separate explicit permission.


### Checkpoint refresh — 2026-12-23, code HEAD 606cbbe1dd3e8ab79510904172b2a3816a160621

- Active branch: `feature/lenya-identity-access-governance-v4`; checkpoint refresh is based on code HEAD `606cbbe1dd3e8ab79510904172b2a3816a160621`.
- Baseline / merge base: `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`.
- Latest observed `origin/development`: `170e6e40d3757aa72937dc0a5dff95359aad4ea6`; this feature branch is 81 commits ahead and 144 behind. Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`.
- The branches remain intentionally diverged. No merge, rebase, cherry-pick or force push was performed. No commit was made to `development` or `main`.

#### Identity/access work completed in this continuation
- Reserved the built-in `owner` role for the two-party ownership-transfer acceptance workflow. Standard member add/update and invitations can no longer assign it; invitation acceptance revalidates role assignability, including legacy invitations.
- API-token authentication now checks the persisted account is enabled and the parent Tenant membership is active on every request, in addition to the existing token hash/revocation/expiry, exact Workspace, active Workspace membership and scope checks.
- Workspace self-leave now locks and verifies the account, active Tenant membership and active Workspace membership before mutating Branch and Workspace memberships; owner self-leave remains blocked until ownership transfer. Audit uses the locked account.
- Invitation acceptance and decline use a locked account row for current-email binding and reject disabled accounts.
- Workspace permission resolution now accepts an explicit Tenant ID at the authorization boundary to avoid resolving custom permissions using an unintended ambient Tenant context.
- Documentation was updated in the identity route matrix and global access-control matrix.

#### Files changed in the continuation
- `app/Support/Workspaces/WorkspacePermission.php`
- `app/Support/Workspaces/WorkspaceAuthorization.php`
- `app/Http/Middleware/AuthenticateApiToken.php`
- `app/Services/Invitations/AcceptWorkspaceInvitation.php`
- `app/Services/Invitations/DeclineWorkspaceInvitation.php`
- `app/Services/Workspaces/LeaveWorkspace.php`
- `tests/Feature/Workspaces/WorkspaceRolesTest.php`
- `tests/Feature/Invitations/WorkspaceInvitationTest.php`
- `tests/Feature/Integrations/PublicApiTokenAccessTest.php`
- `tests/Feature/Workspaces/WorkspaceMembershipLifecycleTest.php`
- `docs/security/identity-route-permission-matrix.md`
- `docs/security/access-control-matrix.md`
- No new migration was created in this continuation.

#### Verification at the exact code HEAD above
- Security dependency audit: success, GitHub Actions run `51208621563`.
- Full test workflow: pending, run `51208621580`; no job result was available when this checkpoint was written.
- MySQL 8.4 workflow: in progress, run `51208621631`; its container initialization was in progress and migration, full Laravel suite and rollback/reapply steps had not started/reported yet.
- No local PHPUnit, static analysis, formatter, route-list, frontend contract, TypeScript or build command was run in this session. Do not mark any of those as passed.
- A previous dynamic route inventory was recorded for older code HEAD `ea1c874a458ca9baf74a75d5c663b3816f58a7ae`; it is historical evidence only and must be regenerated for the eventual final HEAD.

#### Remaining limitations and next steps
1. Inspect exact-HEAD CI runs above; resolve any reproducible failure and validate the resulting new exact HEAD.
2. Run final SQLite and MySQL tests, migration rollback/reapply, frontend contracts, TypeScript/build/static checks and the runtime route/middleware inventory when the implementation is otherwise complete.
3. Review the complete access-control matrix and test object-level cross-Tenant/Workspace denials on the final HEAD.
4. Keep known limitations explicit: PostgreSQL/SQL Server vendor-specific append-only triggers are not implemented; cross-Tenant Workspace ownership transfer is not implemented; automated account anonymization and permanent Workspace purge are disabled; no statutory retention durations are assumed. Workspace closure remains archive/restore.
5. Deliver only this feature branch for local review. Do not merge it into `development` or `main` without Moein's separate explicit permission.


### Runtime route / middleware audit refresh — code commit 606cbbe1dd3e8ab79510904172b2a3816a160621

- CI successfully exported the runtime Laravel route inventory (artifact `17609439015`, run `51208621580`).
- 740 registered routes; 0 unresolved controller or method references.
- 453 identity-sensitive web routes (Tenant, Workspace, Branch, invitation, profile/privacy and account-deletion path sample) all carry `auth`.
- All 86 `/admin/*` routes carry `EnsureGrowthPlatformAdmin`; 87 routes in the full inventory carry that platform-admin middleware.
- All 27 `/api/v1/workspaces/*` routes carry both `api.token` and an `api.scope:*` guard.
- All 39 AI API routes in the route sample carry `AiApiSessionAuth`.
- The SMS delivery-report route carries `sms.delivery-signature`.
- Four intentionally public `/growth/*` routes were reviewed at controller level and are not admin actions: published-media preview checks that the asset is referenced by published content; lead intake validates contact fields and uses a honeypot; experiment assignment validates a 64-hex visitor key; tracking accepts an explicit event allowlist and HMACs pseudonymous visitor/session keys. All four have route-level throttles.
- This route inventory is for code commit `606cbbe...`, the code parent of the subsequent checkpoint-only commit(s). It confirms route/controller resolution and middleware attachment, not every service-level object authorization rule.

### CI progress refresh — code commit 606cbbe1dd3e8ab79510904172b2a3816a160621

- `security-audit`: completed / success, run `51208621563`.
- `tests` / `quality`: in progress, run `51208621580`; route inventory upload succeeded and the full SQLite PHPUnit suite had started. Frontend contracts, static checks, OpenAPI lint, TypeScript build and remaining regression/migration steps had not yet reported completion.
- `operations-mysql`: in progress, run `51208621631`; MySQL 8.4 migrations completed successfully and the full Laravel MySQL suite had started; rollback/reapply remained pending.
- No full test suite is marked passed until the corresponding exact-commit job reports success. The workflows target code commit `606cbbe...`; later checkpoint-only documentation commits do not change application code.


### Latest remote state and verification — 2026-12-23

- Feature branch ref at refresh: `57cfdd890a467b47514663a11bb37abe569eca5b`; latest application-code change before checkpoint-only docs commits: `4a0d1dabe3624890a60d5fbf6708498faa2eb9fa`.
- Latest observed `origin/development`: `212bdb0343b8ad1115d6cd4039fa17b55c13509c`; compare status remains diverged with 84 commits ahead / 147 behind at merge base `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`.
- Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`. No changes were made to either protected branch, and no integration operation was performed.
- Commit `4a0d1da` explicitly threads the resolved Tenant ID through additional WorkspacePermission call sites in the Workspace members controller, public API token middleware and Branch member authorization. This complements the explicit-Tenant checks in WorkspaceAuthorization/WorkspacePermission.
- CI for application-code SHA `4a0d1da`: security audit success (run `51209211563`); full tests pending with no jobs started at last check (run `51209211564`); MySQL workflow in progress at container initialization (run `51209211575`). No exact-SHA PHPUnit, MySQL migrations, full MySQL suite, rollback/reapply, frontend contracts, static checks or production build result is yet recorded.
- The previous MySQL run on predecessor SHA `606cbbe` was cancelled after the migration step had succeeded and the full suite had started; that partial predecessor result is not validation of `4a0d1da`.
- The runtime route inventory was generated successfully for code SHA `606cbbe`; the later `4a0d1da` diff changed permission-resolver call-site arguments only, not routes. Regenerate the inventory at final code HEAD as part of the final validation.


### Latest identity governance refresh — 2026-12-23

- Dedicated branch: `feature/lenya-identity-access-governance-v4`; recorded application/source HEAD: `db23ad26dcb26007d2a92bb48b94825b34d3f9b7`.
- Latest observed `origin/development`: `e6040c43bad70cbbc39256e4be0737fb428ef4bf`; compare status: diverged, 137 commits ahead / 157 behind at merge base `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`. Latest observed `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`. No merge, rebase, cherry-pick or write to either protected branch was performed.
- The last commits complete DB-backed Workspace ownership invariants: ownership-transfer insert validation requires one enabled active owner and an enabled active Workspace recipient; acceptance first promotes the recipient, then marks the transfer accepted, then demotes the prior owner in the same transaction. The database guard permits that ordered transition and rejects direct owner promotion/demotion.
- Workspace membership identity/scope fields are immutable. Active owner assignment, deactivation and deletion are guarded; pending ownership recipients cannot be directly removed or suspended at Workspace/Tenant membership level. The Tenant member service cancels pending recipient transfers and appends the cancellation audit event *before* updating Tenant membership status, satisfying the corresponding MySQL/MariaDB trigger.
- Workspace and Tenant membership lifecycle tests cover pending-transfer cancellation, last-owner safeguards, preserved membership history and DB-level rejection of direct status/role bypasses. MySQL/MariaDB-specific trigger tests skip on non-MySQL drivers; PostgreSQL/SQL Server vendor trigger equivalents are not claimed.
- CI for exact code HEAD `b4d9c5bc3004eb3e940eb73a2a2c98de6f6b78d4`: `security-audit` completed / success (run `51213824715`); SQLite tests run `51213824604` in progress at full PHPUnit suite; MySQL run `51213824629` has completed MySQL 8.4 migrations and is in progress at the full Laravel suite. No full-suite or rollback/reapply success is claimed yet. Route inventory generation/upload succeeded within the quality job before PHPUnit started. No local test command was run in this session.
- Current remaining work: read exact-SHA SQLite and MySQL outcomes and logs; complete MySQL migration rollback/reapply; run/verify frontend contracts, static checks, format, TypeScript/build and regression steps; review Workspace transfer-history deletion/timestamp immutability; regenerate and reconcile full route authorization inventory on final code HEAD; refresh both checkpoints with final results.
- Data handling boundaries remain: linked-account deletion is review-only/manual with no automatic purge or anonymization; Workspace close uses archive/restore; cross-Tenant ownership transfer and automated disposition of personal Workspace data are not implemented. PostgreSQL/SQL Server trigger-equivalent enforcement is not claimed.
- Branch remains independent and review-only. Do not merge it into `development` or `main` without Moein's separate explicit permission.

### Latest implementation and verification — 2026-12-23 (application code HEAD `cfadee3db1c6e90971a06c286f0008092a5f621a`)

- Dedicated branch: `feature/lenya-identity-access-governance-v4`. This section records application code HEAD before the documentation-only checkpoint commit.
- Latest observed `origin/development`: `fb5204412d9d2304fe3f23f1bd082823c94b0b89`; `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`. The branch is diverged from development, 153 commits ahead / 159 behind at merge base `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`. No write, merge, rebase or cherry-pick was made to either protected branch.
- Public API scope authorization now carries the authenticated token's explicit Tenant ID into `RequireApiScope`; the guard requires valid Tenant and Workspace scope and fails closed for missing or mismatched context. Regression tests cover stale ambient Tenant context, missing Tenant scope, and use of the token owner's current Workspace role after demotion.
- `FinancialAccountAuthorization` rechecks enabled account state, active Tenant membership and active Workspace membership before resolving financial permissions. An active Workspace pivot cannot bypass a suspended Tenant membership.
- Workspace ownership is a distinct, two-party lifecycle. The MySQL/MariaDB migration reserves initial Owner assignment for an enabled active Tenant owner, requires a live pending transfer to promote a recipient, verifies the recipient became the active Workspace owner before accepting the transfer, and allows the prior owner to be demoted only after that accepted transition. Direct Owner deactivation/deletion and direct changes to Workspace membership identity/scope are rejected.
- Transfer insertion and state transitions are guarded at the database layer. The immutable audit row preserves Tenant/Workspace/sender/recipient/expiry/creation identity and terminal timestamps; only a pending request can transition to accepted/declined/cancelled/expired. Transfer rows cannot be deleted. Workspace deletion is restricted by the transfer composite foreign key on all supported drivers, with additional MySQL/MariaDB delete triggers.
- Direct Tenant membership deletion is rejected when Workspace membership history exists, when the target is a Tenant Owner, or while the target is a pending transfer recipient. MySQL/MariaDB also rejects direct demotion/suspension of a Tenant Owner and direct suspension of a pending recipient. The authorized Tenant/Workspace membership services cancel pending transfers and append audit events before changing recipient membership status.
- The MySQL/MariaDB-specific migration keeps legacy role-key integrity triggers on rollback. PostgreSQL and SQL Server use the application-level permission and lifecycle services; equivalent vendor trigger enforcement for the MySQL-only owner/transfer rules is not claimed.
- Added/extended tests cover API Tenant scope, current-role token authorization, financial Tenant suspension, Tenant and Workspace recipient cancellation, single-owner safeguards, direct owner assignment/demotion/deactivation/deletion, invitation Owner-role rejection, transfer-state/identity/timestamp immutability, retained transfer/Workspace history, and direct Tenant membership deletion/Owner mutation. MySQL/MariaDB-only trigger tests skip on other drivers; a separate Workspace-history FK test runs across drivers.
- Exact-HEAD CI at checkpoint time: `security-audit` pending (run `51215557996`); SQLite/quality tests pending (run `51215558039`); operations-MySQL pending (run `51215558064`). On predecessor application HEAD `d21c2913a673a56b86e9890387a06cfd025ba208`, MySQL 8.4 migrations completed successfully and the full Laravel suite was still in progress (run `51214973760`). That predecessor run does not validate the subsequent Tenant Owner/history-trigger changes. No full-suite or rollback/reapply result is claimed for `cfadee3`; no local test command was run in this remote-only session.
- The latest quality workflow is expected to regenerate and upload the runtime route inventory for the final code HEAD. The last completed route inventory is historical (740 routes, zero unresolved controller methods at code SHA `606cbbe1dd3e8ab79510904172b2a3816a160621`); do not present it as a new run for `cfadee3`.
- Remaining verification: exact-HEAD full SQLite suite, full MySQL suite, final MySQL and SQLite migration rollback/reapply, frontend contracts, static checks/format, OpenAPI lint, TypeScript/build, route inventory reconciliation and any failures from their logs. Legacy multiple-active-owner data is not rewritten automatically; ownership transfer deliberately refuses an ambiguous Workspace until a single active owner remains.
- Known product/legal boundaries remain: no cross-Tenant Workspace ownership transfer, no automated disposition of personal Workspace data, no linked-account purge/anonymization, and no statutory retention duration is assumed. Workspace closure remains archive/restore. Tenant Owner recovery/succession is not an automated workflow in this branch.
- Keep this branch review-only. Do not merge it into `development` or `main` without Moein's separate explicit permission.

### Final governance refresh — 2026-12-23 (application code HEAD `26c09f53d2aba2094ffa689d07149be51206d044`)

- The Tenant membership database boundary now also makes `tenant_user.role` immutable after creation, blocks direct Tenant Owner role/status changes, and rejects direct deletion of Tenant memberships that have Workspace history. MySQL/MariaDB tests cover member-to-Owner escalation, Owner demotion/suspension and history-preserving deletion.
- This supplements the prior Workspace Owner and transfer state machine: the Tenant service remains the only supported path for member status changes and it cancels/audits pending transfers before suspension. No application role-change service exists for Tenant memberships; provisioning owns the initial Tenant Owner assignment.
- Exact code HEAD CI as of this refresh: `security-audit` completed / success (run `51216020241`); SQLite/quality tests pending (run `51216020290`); MySQL operations in progress (run `51216020221`), with MySQL 8.4 migrations still running at the last status check. These runs are for `26c09f5`. No exact-HEAD full test or migration rollback/reapply result is claimed, and no local test command was run.
- Latest observed `origin/development`: `c9286f219024fb06edfe1bd2c8dc8b598916d59f`; `origin/main`: `0339f608ea3055254128e7008210a1311838a14d`. This branch is diverged, 157 ahead / 162 behind development at merge base `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`; no integration operation occurred.
- All five checkpoint/policy/matrix documents are refreshed in a separate documentation-only commit after the application-code SHA above. Protected branch refs are not changed and this workstream remains unmerged.

### Workspace owner-insert guard — 2026-12-23 (code HEAD `ce95381eab58f4b9eda31999eebc01606c9da687`)

- A final database-boundary review found that the original `workspace_user_validate_role_insert` guard allowed an enabled active Tenant Owner to be inserted as a Workspace Owner even when that Workspace already had an Owner. The insert guard validated the account and Tenant role, but did not limit Owner creation to the initial Workspace owner.
- Added migration `2026_12_23_120002_prevent_workspace_owner_insert_bypass.php`. On MySQL/MariaDB it replaces the insert trigger and rejects any Owner-role insert if a Workspace already has an Owner membership row (active or inactive). Initial Workspace Owner creation remains available only for an enabled active Tenant Owner before an Owner membership exists. Official ownership transfer still uses the guarded membership update + accepted transfer state machine.
- Added `test_mysql_rejects_direct_second_workspace_owner_insert` in `tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php`. It attempts a direct insert for a second active Tenant Owner and asserts the existing Workspace Owner remains and the second Owner row is absent. Vendor-specific trigger tests are skipped on non-MySQL/MariaDB drivers.
- Files changed in this slice:
  - `database/migrations/2026_12_23_120002_prevent_workspace_owner_insert_bypass.php` (new)
  - `tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php`
- The migration's namespace declarations were re-read from GitHub after commit and confirmed to use valid single namespace separators. No local PHP lint or test command was available in this remote-only session.
- Previous exact-code run for `26c09f5`: dependency audit succeeded; MySQL 8.4 migrations succeeded and the full MySQL Laravel suite had started, but later pushes superseded the run before a full-suite or rollback/reapply result was recorded. Do not treat that run as verification of this new guard.
- Exact HEAD CI for `ce95381eab58f4b9eda31999eebc01606c9da687`:
  - `security-audit` run `51217946130`: in progress (Composer dependency audit step).
  - `tests` run `51217946133`: pending; no job result available yet.
  - `operations-mysql` run `51217946173`: in progress at container initialization; migrations, full suite and rollback/reapply have not yet reported.
  - No exact-HEAD full test or migration rollback/reapply result is claimed.
- Latest observed `development`: `0d61d5adfa570b6da6c2e71971682c235788d6bd` is the compare base ref, branch is `161 ahead / 164 behind` at merge base `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`. Latest observed `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- No commit, merge, rebase or cherry-pick was made to `development` or `main`; this branch remains independent and review-only.
- Next: inspect exact-HEAD CI results, resolve reproducible failures, confirm the new migration's up/down/reapply path on MySQL 8.4, then confirm SQLite/quality, frontend/static/build and runtime route inventory results before declaring the branch ready.

#### CI status refresh — exact code HEAD `ce95381eab58f4b9eda31999eebc01606c9da687`

- `security-audit` run `51217946130`: completed / success; Composer and npm dependency audits both succeeded.
- `operations-mysql` run `51217946173`: in progress; container, checkout and PHP setup completed; Composer/application installation was in progress at the last poll. MySQL migration, full Laravel suite and rollback/reapply remain unreported.
- `tests` / quality run `51217946133`: pending; no job result was available.
- These results are for code HEAD `ce95381`. The branch's current tip may advance with documentation-only checkpoint commits; no app-code validation is inferred beyond the exact SHA above.

#### CI progress — migration completion on code HEAD `ce95381eab58f4b9eda31999eebc01606c9da687`

- `security-audit` run `51217946130`: success; Composer and npm dependency audits completed.
- `operations-mysql` run `51217946173`: MySQL 8.4 migrations completed successfully, including migration `2026_12_23_120002_prevent_workspace_owner_insert_bypass.php`; the full Laravel MySQL suite is in progress; rollback/reapply is pending.
- `tests` / quality run `51217946133`: still pending; no job result is available yet.
- No full-suite or rollback/reapply success is claimed for this code HEAD. No local PHP/PHPUnit run was performed.

### Ownership transfer actor identity guard — 2026-12-23 (code HEAD `0ff49400c9ef563846035d5fe95a630d87b2c9c4`)

- A database review found that the existing ownership-transfer immutability trigger compared sender/recipient IDs only when both old and new values were non-null. Because the historical FK columns are nullable with `ON DELETE SET NULL`, a direct SQL update could previously null an actor reference or repopulate a nulled reference.
- Added migration `2026_12_23_120003_enforce_workspace_transfer_actor_immutability.php`. On MySQL/MariaDB it adds a separate `BEFORE UPDATE` trigger using null-safe equality (`<=>`) to reject any direct sender/recipient identity change, including nulling, filling or rebinding either ID.
- The migration does not change the existing FK `ON DELETE SET NULL` definition. MySQL/MariaDB FK cascades are distinct from direct `UPDATE` statements; account-delete retention behavior remains configured through the original FK. This session did not execute a separate account-deletion/FK cascade integration test.
- Added `test_mysql_rejects_direct_mutation_of_transfer_actor_identity` to `tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php`. It asserts direct attempts to null or rebind either actor ID are rejected and original sender/recipient IDs and pending status remain unchanged.
- The preceding slice also added `2026_12_23_120002_prevent_workspace_owner_insert_bypass.php` and `test_mysql_rejects_direct_second_workspace_owner_insert` to prevent creating a second Workspace Owner by direct insert. Both new migration files are present on the current code branch.
- Files changed in the two latest code slices:
  - `database/migrations/2026_12_23_120002_prevent_workspace_owner_insert_bypass.php` (new)
  - `database/migrations/2026_12_23_120003_enforce_workspace_transfer_actor_immutability.php` (new)
  - `tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php`
- The source of migration 120003 was fetched back from GitHub after commit; the PHP namespace/imports and null-safe trigger SQL were verified textually. No local PHP lint or PHPUnit run was available in this remote-only session.
- Exact-code CI for `0ff49400c9ef563846035d5fe95a630d87b2c9c4` at last poll:
  - `security-audit` run `51218429919`: Composer and npm dependency audit steps succeeded; job was still in post-setup cleanup, so final run status had not yet been marked complete.
  - `operations-mysql` run `51218429970`: in progress at MySQL container initialization; migration 120002/120003, full Laravel suite and rollback/reapply had not yet reported.
  - `tests` / quality run `51218429921`: pending; no job result was available.
  - Older runs on `ce95381` and `08f0856` were cancelled by subsequent pushes. They are not final test evidence for `0ff4940`.
- Latest observed `development`: `0f7a8228bbd15826e3c0fdcb80c0c4d7f576e372`; comparison is diverged, 166 commits ahead / 165 behind at merge base `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`. Latest observed `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- No write, merge, rebase or cherry-pick was made to `development` or `main`. The branch remains independent and review-only.
- Next: confirm migration 120003 applies on MySQL 8.4; complete the full MySQL suite and migration rollback/reapply; obtain SQLite/quality, static/frontend/build and route-inventory results for the current code; inspect any failing logs and update this checkpoint before declaring readiness.

### Tenant Owner identity boundary — 2026-12-23 (code HEAD `ed90f31041cdd5bf134694f8af50cfd0d2571ecf`)

- A final privilege-boundary review found that Tenant Owner role updates/deletes were guarded, but a direct insert into `tenant_user` with `role='owner'` was not independently constrained.
- Added migration `2026_12_23_120004_reserve_tenant_owner_identity.php` (MySQL/MariaDB):
  - Only one Tenant Owner membership row may be initialized for a Tenant.
  - The initial Owner row must be active, belong to the Tenant creator or configured personal owner, and reference an enabled account.
  - Other Tenant membership inserts accept only the supported `owner` / `member` role values.
  - Tenant `created_by` and `personal_owner_id` cannot be directly changed after creation; the personal-owner column is already backfilled by earlier migrations before this trigger is installed.
  - The migration's `down()` removes only its two new triggers.
- Provisioning compatibility was verified by code inspection: `ProvisionPersonalTenant` creates the Tenant with `created_by` and `personal_owner_id` set to the same enabled account before attaching that account as the active Owner. Existing legacy business Tenant backfill fixtures likewise use the creator as Owner. No existing application service supports reassignment of Tenant creator/personal-owner identity.
- Added MySQL/MariaDB regression tests in `tests/Feature/Tenancy/TenantMembershipLifecycleTest.php` for direct Tenant Owner insertion and direct mutation of `created_by` / `personal_owner_id`. Adjusted the Workspace Owner insert test to use an ordinary Tenant member, respecting the newly enforced Tenant Owner boundary.
- Files in this slice:
  - `database/migrations/2026_12_23_120004_reserve_tenant_owner_identity.php` (new)
  - `tests/Feature/Tenancy/TenantMembershipLifecycleTest.php`
  - `tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php`
- Exact code HEAD CI as of the latest poll:
  - `security-audit` run `51218978892`: completed / success.
  - `operations-mysql` run `51218978906`: MySQL 8.4 migrations completed successfully with all migrations through `120004`; the full Laravel MySQL suite is in progress; rollback/reapply remains pending.
  - `tests` / quality run `51218979116`: pending; no job result is available yet.
  - No exact-HEAD full test or rollback/reapply success is claimed. No local PHP/PHPUnit run was performed.
- Latest observed `development`: `0f7a8228bbd15826e3c0fdcb80c0c4d7f576e372`; comparison is diverged, 171 commits ahead / 165 behind at merge base `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`. Latest observed `main` remains `0339f608ea3055254128e7008210a1311838a14d`.
- No write, merge, rebase or cherry-pick was made to `development` or `main`. This branch remains independent and review-only.
- Next: read exact-HEAD MySQL full-suite outcome and migration rollback/reapply, then exact-HEAD SQLite/quality, static/frontend/build and route-inventory results. Fix reproducible failures and refresh this checkpoint before declaring readiness.

### Correction — preserve supported multiple Tenant Owners (2026-12-23)

- Review of `TenantMembershipLifecycleTest::test_tenant_owner_cannot_suspend_themselves_or_another_tenant_owner` confirmed that the current Tenant model supports multiple Tenant Owner memberships. The first version of migration `120004` incorrectly attempted to restrict a Tenant to one Owner and to the creator/personal owner only.
- Corrected `2026_12_23_120004_reserve_tenant_owner_identity.php`: it now creates only the MySQL/MariaDB trigger `tenants_preserve_owner_identity`, protecting immutable `tenants.created_by` and `tenants.personal_owner_id`. It no longer creates a Tenant Owner membership-insert trigger or imposes a single-Tenant-Owner rule.
- Removed the unsupported direct Tenant Owner-insert test. Kept the creator/personal-owner immutability regression test and the existing multi-Owner lifecycle test. The Workspace Owner-insert restriction remains independently enforced by migrations 120001/120002.
- This correction deliberately leaves Tenant Owner assignment policy unchanged: a dedicated authorized Tenant Owner grant/invitation lifecycle is not implemented here, so no database claim is made that arbitrary Tenant Owner inserts are blocked. Existing Owner role updates/deletes and membership-history protections remain as previously documented.
- CI on superseded code HEAD `ed90f31041cdd5bf134694f8af50cfd0d2571ecf` is not final validation: security audit succeeded, MySQL migrations succeeded and the full MySQL suite had started, but later code pushes cancelled/superseded the runs before the suite and rollback/reapply concluded.
- Latest corrected code HEAD: `dbe4c142223511a617ea87240df26fbec9eb278b`.
  - `security-audit` run `51219428674`: queued.
  - `tests` / quality run `51219428615`: pending.
  - `operations-mysql` run `51219428649`: pending.
  - No exact-HEAD audit, full suite, migration or rollback/reapply result is claimed yet.
- Latest observed `development`: `0f7a8228bbd15826e3c0fdcb80c0c4d7f576e372`; comparison at this update: `174 ahead / 165 behind` at merge base `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`. Latest observed `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- No protected branch writes or integration actions were performed.

#### Latest CI poll — corrected Tenant identity migration (code HEAD `dbe4c142223511a617ea87240df26fbec9eb278b`)

- `security-audit` run `51219428674`: completed / success; Composer and npm dependency audits both passed.
- `operations-mysql` run `51219428649`: MySQL 8.4 container/setup and Composer install completed; the migration step is still in progress. The full Laravel suite and rollback/reapply remain pending.
- `tests` / quality run `51219428615`: pending; no jobs/results are available yet.
- Do not infer the final Tenant trigger behavior from the earlier `ed90f` run. The corrected migration has not yet finished its exact-HEAD MySQL migration stage.
- Branch tip at this checkpoint refresh is documentation-only; application code remains `dbe4c142223511a617ea87240df26fbec9eb278b`.

### MySQL full-suite result — code HEAD `dbe4c142223511a617ea87240df26fbec9eb278b` (2026-12-23)

- Exact application-code run: `operations-mysql` `51219428649`.
- Result: MySQL 8.4 schema migrations succeeded; the complete Laravel test command failed; the workflow's final `migrate:rollback --step=3` followed by `migrate` succeeded.
- Test totals: **1,908 passed, 59 failed, 3 skipped** (22,161 assertions). This is not a green MySQL suite.
- Failure output is dominated by `QueryException` raised by the new Workspace/Tenant history and owner triggers, affecting existing test fixtures and legacy lifecycle paths. Representative trigger messages:
  - `Active owners and pending ownership recipients must use the authorized membership lifecycle`
  - `Tenant owner identity is reserved; cancel pending ownership transfers before suspending a recipient`
  - `Ownership transfers require one active owner and an enabled active Workspace recipient`
  - `Initial Workspace ownership requires an enabled active Tenant owner and no prior Workspace owner membership`
  - `Tenant owners and memberships with Workspace history cannot be deleted directly`
  - `An active Workspace owner can only be demoted through an accepted ownership transfer`
  - `Workspace invitations cannot grant ownership and must use a valid scoped role`
- Affected test families include AI workspace actions, Financial account access, Public API token access, Workspace invitations, Loyalty, Payroll, Tenant lifecycle, Workspace capabilities, Branch lifecycle, Workspace switching, profile/preferences and tax fiscal memory. The failures require triage to distinguish legitimate security-boundary rejection from code paths/fixtures that must use an authorized lifecycle; do not weaken the triggers wholesale.
- Dependency audit on the same application code SHA: `security-audit` run `51219428674` completed / success (Composer and npm).
- SQLite/quality run `51219428615` was cancelled/superseded after later branch commits; it does not provide a pass/fail result for current code. No exact-code SQLite/quality pass is recorded.
- No local PHP, PHPUnit or MySQL test was run in this remote-only session.
- At report time, branch ref was documentation-only tip `535cdcef623465d46e826e877852d6e002a276bc`; application code remains `dbe4c142223511a617ea87240df26fbec9eb278b`.
- Latest observed `development`: `46c7514015246b89a4749e55d403529398f89a18`; `main`: `0339f608ea3055254128e7008210a1311838a14d`. Compare: `176 ahead / 167 behind` at merge base `32dc5504b592f7bfc612dd1c12dbb10764efa5c0`.
- No write or integration operation was performed on `development` or `main`.
- Next work: classify all 59 failures; correct only legitimate caller/fixture/service incompatibilities while preserving real authorization and history protections; rerun exact MySQL suite, migrations/rollback and SQLite/quality; regenerate final route inventory and update this checkpoint.
