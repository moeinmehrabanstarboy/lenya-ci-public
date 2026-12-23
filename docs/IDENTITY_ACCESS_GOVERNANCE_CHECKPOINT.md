# Identity Access Governance — Development Checkpoint

Last refreshed: 2026-12-23  
Dedicated branch: \`feature/lenya-identity-access-governance-v5\`  
Repository: \`moeinmehrabanstarboy/lenya-ci-public\`

## Git state

- Dedicated branch: `feature/lenya-identity-access-governance-v5`.
- Latest source-code commit: `d75d6247bafba6bdd5288c9179fdceafd79f1526`; current branch HEAD before this Checkpoint refresh: `8f9dba48a96afa908a326f661aaa4b4fd557f90c`.
- Latest observed `development`: `409860b87376518ebb271620b8bd512e3f84556d`; `main`: `0339f608ea3055254128e7008210a1311838a14d`.
- Feature comparison: **125 ahead / 58 behind**, merge base `c23711bbd326e99baca11f8cb275e050b13dd482`. The branches are diverged. No rebase, merge or cherry-pick is authorized.
- No write to `development` or `main` was made. No PR integration was performed. All changes remain on the dedicated feature branch.

## Implemented

### Custom Workspace roles
- Workspace ownership is not assignable. WorkspacePermission::isAssignableRole returns false for owner while the built-in owner permissions remain resolvable for the current owner. ManageWorkspaceMembers rejects owner for direct add/update; CreateWorkspaceInvitation and AcceptWorkspaceInvitation reject owner, including legacy or forged invitation records. Only the locked ownership-transfer acceptance workflow can promote a member to owner.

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

- Latest runtime route artifact: `17688540535`, generated from route-definition snapshot `71adb14080b0c23f8b48ffb8dc4fb1e461476f27`. No route definition file changed after that snapshot.
- **748** runtime Laravel routes; **0** unresolved Controller/method references.
- **416** browser Workspace routes across **47** Controller classes; all carry `auth`, and **363** also carry `verified`.
- **27** versioned token API Workspace routes across two controllers; all carry `api.token` plus `api.scope:...`. Total browser/API Workspace routes: **443** (416 + 27), correcting the earlier estimate 449.
- **71** browser Workspace routes carry only the generic `web;auth;verified` tuple and rely on controller/service authorization checks; the remaining 345 carry additional Tenant/Workspace/module/throttle middleware.
- **75** routes without the ordinary `auth` or `api.token` alias are classified by alternate AI-session, guest, public, signed callback, DevTools, health and private-storage boundaries in the route matrix.
- The two Laravel 13 local private-storage routes require signed URL/upload boundaries; they are not arbitrary anonymous file endpoints.

### Documentation
- Added \`docs/security/identity-route-permission-matrix.md\`.
- Added \`docs/security/identity-data-retention-policy.md\`.
- The matrix contains the full runtime route inventory and identity/Workspace middleware classifications. It does not prove every service-level Permission/Policy branch for every business action.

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

1. `2026_12_23_130001_create_account_deletion_requests_table.php`
2. `2026_12_23_130002_create_account_deletion_request_events_table.php`
3. `2026_12_23_170000_create_workspace_permission_definitions_table.php`

The account-deletion event migration uses explicit foreign-key name `acct_del_req_event_request_fk` to remain within MySQL identifier limits. The custom Permission migration uses a composite Tenant/Workspace foreign key and scoped unique constraints.

## Added regression coverage

- \`WorkspaceRolesTest\`: 4 tests for assigned role re-key/reassignment, stable unassigned role identity, isolated role copy and reserved system names.
- \`WorkspaceOwnershipTransferTest\`: 3 tests for disabled/inactive accounts and sender eligibility changing after a request.
- \`AccountDeletionRequestTest\`: 7 tests for manual-review request, cancellation, unlinked-account behavior, admin workflow, allowlist/self-review rejection and append-only event behavior.
- Total new/extended focused cases: **24** across custom roles (6), ownership transfer (3), account deletion review (7), disabled platform-admin guard (1), invitation acceptance (3), Workspace restore (2), and Public API token boundary (2).

## Actual CI status

### Last completed dual-engine CI

- Source head `372a8567b7aff7774d8ad28f3cc83e4d0b0c8b8b`: full SQLite PHPUnit, SQLite purchase-receipt checks, SQLite workflow regressions, SQLite migration rollback/reapply, Static Quality and OpenAPI lint all succeeded.
- The same `372a856` MySQL 8.4 run succeeded at migration, complete Laravel PHPUnit suite and migration rollback/reapply.
- Dependency security audit succeeded on both `372a856` and `d75d624`.

### Latest exact-code CI

- Current source head: `d75d6247bafba6bdd5288c9179fdceafd79f1526`.
- `security-audit` run `51404411174`: **success**.
- `operations-mysql` run `51404411144`: **success**. MySQL 8.4 migrations, the complete Laravel PHPUnit suite, and rollback/reapply of the latest migrations all completed successfully.
- `tests` run `51404411300`: **in progress** at last poll; `quality` job had entered the full SQLite PHPUnit suite. Route inventory export and upload had succeeded; SQLite purchase-receipt, workflow, migration rollback, static quality, OpenAPI, Frontend contracts and Frontend build steps had not yet reached final results.
- The previous source run `51403401174` on `21cfd99` passed full SQLite PHPUnit, purchase-receipt checks, SQLite workflow regressions, SQLite migration rollback/reapply, Static Quality and OpenAPI lint. Its Frontend contract step reported 38 failures: the two Settings failures were fixed in later commits; one Auth password-label failure was fixed by making the test locale-aware; the other 35 were in parallel workstreams (dashboard, finance, Persian calendar, operations, announcements, design system and UX/navigation). The `d75d624` run is the authoritative validation after all three mission-owned test fixes.
- Oxfmt workflow run `51403052970` succeeded and formatted the two Settings contract files. The temporary formatter workflow was removed; no temporary CI workflow remains.
- The Frontend build was skipped in the previous source run because Frontend contracts failed. Do not mark the Frontend build complete until the `d75d624` run reaches that stage.
- No local PHP/PHPUnit/MySQL/Frontend build was run in this remote-only session.

## Remaining work / limitations

1. Complete exact-SHA tests run `51404411300`; confirm SQLite, Frontend contracts and Frontend build on `d75d624`.
2. The MySQL 8.4 suite and migration rollback/reapply are green on `d75d624`; do not rerun them absent a code change affecting PHP/database/migrations.
3. If the corrected Settings and locale-aware password assertions pass, leave the remaining parallel-workstream contract failures to their owners rather than expanding this branch into unrelated dashboard/finance/UX fixes.
4. Dynamic Workspace Permission definitions, scoped role assignment, audit and guarded deletion are implemented. They are metadata and assignable role grants; every concrete business service must explicitly enforce its dynamic key before that key protects a real operation.
5. The permission resolver reads grants directly from the database, so there is no permission cache to invalidate.
6. No account anonymization or automatic deletion of linked accounts is implemented. Legal/product retention decisions and shared-data ownership rules must be approved before any irreversible erasure workflow is added.
7. No permanent Workspace deletion is added; the existing archive/restore flow retains data.
8. Runtime route inventory remains valid while route files stay unchanged; regenerate it after any route-definition edit.

## Exact next step

Poll tests run `51404411300` through completion for source `d75d624`, record Frontend contract and build results, then refresh this Checkpoint. MySQL and security audit are green. The branch is diverged from current development; do not rebase or merge. Never integrate without separate explicit Moein approval.

## Latest continuation checkpoint — 2026-12-23 (Assistant 3)

- Source-code head: `d75d6247bafba6bdd5288c9179fdceafd79f1526`; the Checkpoint docs-only refresh follows this source state.
- Current `development`: `409860b87376518ebb271620b8bd512e3f84556d`; `main`: `0339f608ea3055254128e7008210a1311838a14d`; comparison: 125 ahead / 58 behind, merge base `c23711bbd326e99baca11f8cb275e050b13dd482`.
- Oxfmt succeeded on the two Settings contract tests (run `51403052970`); temporary formatter workflow was removed after use.
- Settings session-date assertion matches the JSX `date: formatLocaleDateTime(..., locale,)` argument shape; appearance contract checks the idempotence guard, update action and onboarding completion.
- Auth password-visibility contract checks locale-aware `security.password.show` / `security.password.hide` keys and `aria-label`/`aria-pressed` behavior; no hard-coded Persian labels.
- Security audit run `51404411174` on `d75d624`: **success**.
- MySQL run `51404411144` on `d75d624`: **success**, including migrations, complete Laravel suite and rollback/reapply.
- Tests run `51404411300` on `d75d624`: **in progress**, full SQLite PHPUnit suite active at last poll; no failing step recorded yet.
- No writes to `main`/`development`, no merge/rebase.
