# Identity, Access and Workspace Governance — Development Checkpoint

- Repository: `moeinmehrabanstarboy/lenya-ci-public`
- Mission branch: `feature/lenya-identity-access-governance`
- Base branch: `development`
- Base commit: `abdd55484c8502d63508554e6a93f324cce50d04`
- Implementation HEAD before this checkpoint documentation commit: `9b9b1d0267b8db308e5c6cfa84d6e8907693ee70`
- `main` observed at mission start and before this checkpoint: `0339f608ea3055254128e7008210a1311838a14d` (unchanged).
- Branch comparison before this checkpoint: 20 commits ahead of `development`, 0 behind.
- Branch scope: this checkpoint belongs only to `feature/lenya-identity-access-governance`. No changes have been made to `main` or `development`.
- Merge/rebase/cherry-pick/PR/release: none.

## Architecture found at mission start

The base branch already had substantial identity and access infrastructure. The following was reused instead of rebuilt:

- `User`, `Tenant`, `Workspace`, `WorkspaceRole`, `WorkspaceInvitation`, `WorkspaceOwnershipTransfer`, and `BranchMembership` models.
- Separate Tenant, Workspace and Branch membership status; `tenant_user.status` and `users.disabled_at` already existed in migrations.
- `WorkspacePermission`, `WorkspacePermissionCatalog`, `WorkspaceAuthorization`, and exact Tenant/Workspace-scoped custom role resolution.
- `EntitlementService` for workspace/member/branch quota and read-only behavior.
- Custom role DB triggers protecting assigned role definitions and preventing cross-workspace role-key assignment.
- Invitation create/accept/decline/revoke/resend lifecycle; hashed invitation tokens.
- Ownership transfer request/accept/decline/cancel/expiry with transactional locks.
- Workspace archive/restore preserving data.
- Append-only audit events and existing account-disable middleware.

No general permission cache was found in the resolver path; custom role permissions are read in the exact active Tenant/Workspace scope. No cache invalidation layer was added.

## Delivered in this continuation

### Custom roles

- Added `ManageWorkspaceRoles::update()` and the PATCH controller/route.
- Role update checks active Workspace authorization, owner/Admin authority, exact role scope and current actor delegation ceiling.
- Edit is rejected while any membership or invitation references the role. Existing assigned-role definitions stay immutable to avoid silently changing access for current users/invitees.
- UI supports editing an unused role and copying an existing role to a new role; it displays usage counts and blocks unsafe operations.
- Audit event `workspace.role.updated` records validated before/after names and permission-key arrays.
- The custom role catalog remains centrally defined. Arbitrary permission strings are not exposed because they would not be executable/authorized by current backend action guards.

### Account and API identity safeguards

- `AuthenticateApiToken` rejects disabled accounts and inactive Tenant membership rows.
- `ProfileController::canDeleteAccount()` checks every Tenant pivot row, including inactive history, and Branch membership history before allowing physical deletion.
- Public API token checks remain layered: token validity and Workspace binding, enabled account, active Tenant membership, active Workspace membership, unarchived Workspace and token scope.

### Tenant lifecycle consistency

- Workspace invitations can create a new Tenant membership only when no Tenant membership row exists.
- An existing inactive Tenant membership is not silently reactivated by accepting a Workspace invitation; the invitation remains pending with a validation error.
- Ownership transfer request and acceptance now require active Tenant membership for the recipient; disabled recipients are denied.
- Personal Workspace finance entitlement now checks active Tenant-owner status, not merely the presence of an owner pivot row.

### Documentation

- Updated `docs/security/access-control-matrix.md`.
- Added `docs/security/identity-route-permission-matrix.md` with current web route names, request-wide gates, role/membership invariants, lifecycle actions and public API scope-to-permission mapping.
- Added a mission-scoped entry to `docs/DEVELOPMENT_CHECKPOINT.md`.

## Files changed

- `app/Http/Controllers/Settings/ProfileController.php`
- `app/Http/Controllers/Workspaces/WorkspaceMembersController.php`
- `app/Http/Middleware/AuthenticateApiToken.php`
- `app/Services/Audit/RecordAuditEvent.php`
- `app/Services/Invitations/AcceptWorkspaceInvitation.php`
- `app/Services/Subscriptions/EntitlementService.php`
- `app/Services/Workspaces/ManageWorkspaceRoles.php`
- `app/Services/Workspaces/RespondToWorkspaceOwnershipTransfer.php`
- `app/Services/Workspaces/TransferWorkspaceOwnership.php`
- `docs/DEVELOPMENT_CHECKPOINT.md`
- `docs/security/access-control-matrix.md`
- `docs/security/identity-route-permission-matrix.md`
- `resources/js/pages/workspaces/members/index.tsx`
- `routes/web.php`
- `tests/Feature/Integrations/PublicApiTokenAccessTest.php`
- `tests/Feature/Invitations/WorkspaceInvitationTest.php`
- `tests/Feature/Settings/ProfileUpdateTest.php`
- `tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php`
- `tests/Feature/Workspaces/WorkspaceRolesTest.php`

## Migrations / data

- No new migration was required or created.
- No database migration was executed.
- No data was deleted, anonymized, rewritten, or backfilled.
- Existing `tenant_user.status`, `users.disabled_at`, Workspace membership status and role table constraints were reused.

## Tests — authored, not run

The following regression tests were added or extended:

- `tests/Feature/Workspaces/WorkspaceRolesTest.php`
  - `test_unassigned_custom_role_can_be_edited_and_permission_changes_are_audited`
  - `test_assigned_custom_roles_cannot_be_edited_and_admin_grants_are_bounded_by_the_catalog`
  - `test_workspace_owner_can_update_an_unused_custom_role_through_the_authorized_route`
- `tests/Feature/Integrations/PublicApiTokenAccessTest.php`
  - `test_api_tokens_reject_disabled_accounts_and_inactive_tenant_memberships`
- `tests/Feature/Settings/ProfileUpdateTest.php`
  - `test_inactive_tenant_membership_still_blocks_physical_account_deletion`
- `tests/Feature/Invitations/WorkspaceInvitationTest.php`
  - `test_workspace_invitation_does_not_implicitly_reactivate_a_suspended_tenant_membership`
- `tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php`
  - `test_owner_cannot_transfer_to_a_workspace_member_with_inactive_tenant_membership`
  - `test_pending_ownership_transfer_is_cancelled_when_recipient_loses_tenant_membership`

**Verification truth:** No tests, static analysis, formatters, migrations, builds, CI workflows or browser checks have been executed in this mission yet. All the tests above are source additions only; no successful result is claimed.

## Open work and known limitations

1. Complete the repository-wide Route-to-authorization audit, including all API v1 and feature-specific routes. The route matrix is not yet a full route:list coverage proof.
2. Build an explicit Tenant-level membership management/restoration workflow. Invitation acceptance now fails closed for a suspended Tenant pivot, but this mission has not yet added the authorized restoration UI/API.
3. Design account data export/anonymization and retention workflow. Current physical deletion checks are conservative but are not a full anonymization or erasure system. No legal retention policy is assumed.
4. Finish integration review of UI and backend behavior for roles, invitation state, member status, ownership and archived Workspaces.
5. Final test phase still required: PHPUnit feature/unit suites; SQLite/MySQL migration and concurrency checks; route permission coverage; public API scope and tenant-isolation tests; PHP formatting/static analysis; frontend tests/type-check; production build; security review. Record all failures honestly and do not weaken assertions.

## Exact next action

Continue with Tenant-level membership administration/restoration and the comprehensive route authorization inventory. Preserve account and Workspace history. Keep all commits on `feature/lenya-identity-access-governance`; leave `development` and `main` untouched. Do not merge, rebase, cherry-pick, open or merge a PR without explicit separate permission from Moein.
