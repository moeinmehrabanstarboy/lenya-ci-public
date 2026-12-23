# Identity Access Governance — Development Checkpoint

Last refreshed: 2026-12-23  
Dedicated branch: \`feature/lenya-identity-access-governance-v5\`  
Repository: \`moeinmehrabanstarboy/lenya-ci-public\`

## Git state

- Branch was created from the exact \`origin/development\` HEAD \`c23711bbd326e99baca11f8cb275e050b13dd482\`.
- Latest source implementation head reviewed: `c8d5452a7d48e7c82cbdbd88827af1d6410e3339`. This checkpoint refresh is a documentation-only commit.
- Latest observed `origin/development`: `5112431da904ebc620f5507902d0964e4d0d4e64`; current comparison: **69 commits ahead / 5 behind**, merge base `c23711bbd326e99baca11f8cb275e050b13dd482`. Development advanced by five commits since branch creation; the only overlapping path is `docs/DEVELOPMENT_CHECKPOINT.md`. No product/code file overlap was found. Do not merge/rebase those commits.
- \`origin/main\` remained \`0339f608ea3055254128e7008210a1311838a14d\`, unchanged from mission start.
- No merge, rebase, cherry-pick, PR, force push or write to \`main\`/\`development\` was performed. Existing v1-v4 identity branches were not edited.
- Changes were committed remotely only on this dedicated v5 branch using sequential content updates.

## Implemented

### Custom Workspace roles
- Expanded \`ManageWorkspaceRoles\` to create, update, copy and delete custom roles.
- Role update/copy resolves the role only under the exact Tenant + Workspace + role key.
- Unassigned role edits preserve the existing identity. For assigned roles, edit uses a new UUID and transactionally moves all membership/invitation references while respecting the database's immutable-assigned-role triggers; the previous row is retired only after it has no references. Copy receives a fresh UUID and copies no assignments.
- Workspace Owner/Admin checks, active membership checks and actor-held permission delegation checks are enforced at the service boundary.
- Reserved system role names are rejected; duplicate names are checked case-insensitively within the Workspace.
- Removed the initially-added arbitrary 50-role cap; no custom-role quota was defined by the current entitlement catalog.
- Added PATCH update and POST copy endpoints; removed duplicate POST/DELETE role route declarations.
- Added UI controls for create/edit/cancel/copy and retained existing role display/delete flows.
- Added audited role update/copy events with bounded before/after permission snapshots and old/new role IDs and UUIDs. The audit metadata allowlist, validator and payload size guard were updated consistently.

### Workspace ownership transfer
- Request and response services now lock/recheck account rows and Tenant membership rows in stable ID order.
- Sender and recipient must be enabled accounts and active members of the same Tenant; recipient must be an active Workspace member.
- Acceptance rechecks both parties, transfer state/expiry, Workspace archive state and exact active owner count in the same transaction.
- Recipient promotion, transfer acceptance and former-owner demotion are committed atomically. If sender/recipient eligibility has changed, the transfer is cancelled and ownership is not altered.
- Added regression tests for disabled recipients, inactive Tenant members and a sender disabled after the transfer request.

### Account deletion review
- Extracted the existing physical-deletion eligibility rule into \`AccountDeletionEligibility\`.
- Unlinked accounts retain the password-confirmed physical deletion path. Accounts with Tenant/Workspace/Branch membership history or Tenant creator/owner references are not physically deleted by this feature.
- Added request, cancel and platform-admin review services, models, event history and migrations.
- New profile routes require recent password confirmation. A user can cancel only a still-pending request.
- Platform admin review is allowlist-protected, blocks self-review, and supports pending → in_review → rejected or approved_for_manual_processing transitions.
- Approval means manual processing only; it does not delete, disable or anonymize the account.
- Request transition events are append-only through Eloquent model hooks. No DB trigger was added because the previous identity branch showed broad legacy-suite regressions from restrictive triggers.
- Platform Admin queue and profile status/request UI were added. Internal admin review notes are not exposed in the account profile.
- Profile copy is translated for fa/en/zh/fr/ru.
- Added a conservative retention-policy document. No retention period or automatic anonymization is assumed without product/legal approval.

### Membership and API lifecycle follow-up
- Invitation acceptance now locks the account, rejects `disabled_at` accounts, locks the Tenant membership and rejects an existing inactive Tenant membership. It creates an active Tenant membership only when no Tenant membership row exists; accepting a Workspace invitation cannot reactivate a suspended Tenant member.
- Workspace restore now locks/rechecks the account, active Tenant membership and active Workspace-owner membership before checking archived state and plan capacity.
- Public API token authentication now requires the token owner account to be enabled and the exact Tenant membership to be `active`, in addition to the existing token revocation/expiry/hash, exact Workspace, active Workspace membership, Branch scope and API scope checks. This closes the stale-Workspace-membership path after Tenant suspension.
- Added tests for disabled/inactive API token owners, disabled/inactive invitation recipients, and disabled/suspended Workspace restore callers. Duplicate test imports/methods found during CI review were removed.

### Runtime route coverage
- Inventory snapshot at `c8d5452a7d48e7c82cbdbd88827af1d6410e3339`: 746 runtime routes, 0 unresolved controller/method references (artifact 17668343509); 414 browser Workspace routes across 42 Controller classes (all `auth`, 361 `verified`); 71 generic `web;auth;verified` routes reviewed at service boundaries; 27 versioned token API Workspace routes across two controllers.
- No route definition file changed after the inventory snapshot. `docs/security/identity-route-permission-matrix.md` now documents the exact counts, API token authorization chain and lifecycle regression boundaries.

### Documentation
- Added \`docs/security/identity-route-permission-matrix.md\`.
- Added \`docs/security/identity-data-retention-policy.md\`.
- The matrix is an identity-focused source inventory, not yet a full generated matrix for every application route.

## Changed files

- \`app/Http/Controllers/PlatformAdmin/AccountDeletionRequestController.php\` (new)
- `app/Http/Middleware/AuthenticateApiToken.php`
- `app/Http/Middleware/EnsureGrowthPlatformAdmin.php`
- \`app/Http/Controllers/Settings/ProfileController.php\`
- \`app/Http/Controllers/Workspaces/WorkspaceMembersController.php\`
- \`app/Models/AccountDeletionRequest.php\` (new)
- \`app/Models/AccountDeletionRequestEvent.php\` (new)
- \`app/Services/Audit/RecordAuditEvent.php\`
- \`app/Services/Identity/AccountDeletionEligibility.php\` (new)
- \`app/Services/Identity/CancelAccountDeletionRequest.php\` (new)
- \`app/Services/Identity/RequestAccountDeletion.php\` (new)
- \`app/Services/Identity/ReviewAccountDeletionRequest.php\` (new)
- `app/Services/Invitations/AcceptWorkspaceInvitation.php`
- \`app/Services/Workspaces/ManageWorkspaceRoles.php\`
- `app/Services/Workspaces/RestoreBusinessWorkspace.php`
- \`app/Services/Workspaces/RespondToWorkspaceOwnershipTransfer.php\`
- \`app/Services/Workspaces/TransferWorkspaceOwnership.php\`
- \`database/migrations/2026_12_23_130001_create_account_deletion_requests_table.php\` (new)
- \`database/migrations/2026_12_23_130002_create_account_deletion_request_events_table.php\` (new; explicit short MySQL FK name)
- \`resources/js/lib/locale.ts\`
- \`resources/js/pages/admin/account-deletion-requests/index.tsx\` (new)
- \`resources/js/pages/admin/dashboard.tsx\`
- \`resources/js/pages/settings/profile.tsx\`
- \`resources/js/pages/workspaces/members/index.tsx\`
- \`routes/growth.php\`
- \`routes/settings.php\`
- \`routes/web.php\`
- \`tests/Feature/Settings/AccountDeletionRequestTest.php\` (new)
- `tests/Feature/Integrations/PublicApiTokenAccessTest.php`
- `tests/Feature/Invitations/WorkspaceInvitationTest.php`
- `tests/Feature/PlatformAdmin/PlatformAdminDashboardTest.php`
- `tests/Feature/Workspaces/WorkspaceArchiveLifecycleTest.php`
- \`tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php\`
- \`tests/Feature/Workspaces/WorkspaceRolesTest.php\`
- \`docs/security/identity-route-permission-matrix.md\` (new)
- \`docs/security/identity-data-retention-policy.md\` (new)

## Migrations

1. \`2026_12_23_130001_create_account_deletion_requests_table.php\`
2. \`2026_12_23_130002_create_account_deletion_request_events_table.php\`

The second migration uses explicit foreign-key name \`acct_del_req_event_request_fk\`; the original generated MySQL name exceeded MySQL's identifier length limit and was corrected before the latest CI attempt.

## Added regression coverage

- \`WorkspaceRolesTest\`: 4 tests for assigned role re-key/reassignment, stable unassigned role identity, isolated role copy and reserved system names.
- \`WorkspaceOwnershipTransferTest\`: 3 tests for disabled/inactive accounts and sender eligibility changing after a request.
- \`AccountDeletionRequestTest\`: 7 tests for manual-review request, cancellation, unlinked-account behavior, admin workflow, allowlist/self-review rejection and append-only event behavior.
- Total new/extended focused cases: **21** across custom roles (4), ownership transfer (3), account deletion review (7), disabled platform-admin guard (1), invitation acceptance (2), Workspace restore (2), and Public API token boundary (2).

## Actual CI status

### Historical failures and corrections

- Earlier MySQL/SQLite runs failed before PHPunit execution because `WorkspaceInvitationTest.php` imported `AuthorizationException` twice. The duplicated import has been removed. The same test suite exposed duplicate imports in `WorkspaceArchiveLifecycleTest.php`; those are also removed, and the two restore methods now appear exactly once.
- On the same earlier MySQL run, MySQL 8.4 migrations succeeded and the latest migration rollback/reapply step succeeded. The Full Laravel Suite itself stopped at the duplicate-import fatal error; it is not counted as a pass.
- The previous role-update failure caused by the immutable-assigned-role DB triggers has been corrected: assigned roles are replaced transactionally while all membership/invitation references are preserved; unassigned roles retain their identity. No trigger was disabled or removed.
- The previous disabled-platform-admin assertion mismatch was corrected to reflect the global account middleware's login redirect, while a direct Middleware test still asserts 403.

### Latest exact-code CI run

For source implementation head `c8d5452a7d48e7c82cbdbd88827af1d6410e3339`:
- `security-audit` run `51348957909`: **success**.
- `tests` run `51348958000`: **pending** at the last poll; no final SQLite/full-quality conclusion recorded.
- `operations-mysql` run `51348957897`: **in progress** at the last poll; MySQL migration, full Laravel suite and rollback/reapply results are not yet final.
- No PHPUnit, MySQL, PHPStan or frontend build was run locally in this remote-only session. Do not mark the suite green until the latest exact-code Jobs complete.
- Runtime route snapshot at `c8d5452a7d48e7c82cbdbd88827af1d6410e3339`: 746 routes, 0 unresolved controller/method references (artifact 17668343509); 414 browser Workspace routes across 42 Controller classes (all `auth`, 361 `verified`); 71 had only the generic `web;auth;verified` middleware and were reviewed at Controller/Service boundaries; 27 versioned token API routes used `api.token` plus `api.scope`. No `routes/*` file changed after this snapshot.

## Remaining work / limitations

1. Poll exact-head SQLite/quality and MySQL 8.4 full suite + rollback/reapply; fix confirmed failures without weakening assertions or broad auth protections.
2. Complete CI static analysis, frontend build/type validation and relevant targeted regression checks.
3. Re-run or retrieve a route inventory artifact if route definitions change; current snapshot remains valid because no routes file changed after the recorded inventory commit.
4. The central Workspace Permission Catalog exposes a finite list of assignable keys. Workspace-scoped role grants are implemented, but arbitrary administrator-defined new Permission identifiers per Workspace are not implemented; such keys would need real action consumers and a catalog/schema/UI design.
5. The permission resolver currently reads grants directly from the database, so there is no permission cache to invalidate.
6. No account anonymization or automatic deletion of linked accounts is implemented. Legal/product retention decisions and shared-data ownership rules must be approved before any irreversible erasure workflow is added.
7. No permanent Workspace deletion is added; the existing archive/restore flow retains data.

## Exact next step

Check Actions runs `51348958000`, `51348957897` and `51348957909` for source head `c8d5452a7d48e7c82cbdbd88827af1d6410e3339`. Fix only confirmed failures on this branch, then refresh both checkpoints with exact results. The branch is 5 commits behind current development; do not rebase or merge. Never integrate this branch without separate explicit Moein approval.
