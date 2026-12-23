# Identity Access Governance — Development Checkpoint

Last refreshed: 2026-12-23  
Dedicated branch: \`feature/lenya-identity-access-governance-v5\`  
Repository: \`moeinmehrabanstarboy/lenya-ci-public\`

## Git state

- Branch was created from the exact \`origin/development\` HEAD \`c23711bbd326e99baca11f8cb275e050b13dd482\`.
- Last implementation commit observed before this checkpoint: \`e5288be3c32f6aebc8f442ee900bc50b8707ea71\` (\`Remove arbitrary custom role count cap\`).
- At the same observation, \`origin/development\` was \`955dced78db8a5d6a9e2e3b959f2fb233798e6ce\`; comparison: **41 commits ahead / 2 behind**, merge base \`c23711bbd326e99baca11f8cb275e050b13dd482\`.
- \`origin/main\` remained \`0339f608ea3055254128e7008210a1311838a14d\`, unchanged from mission start.
- No merge, rebase, cherry-pick, PR, force push or write to \`main\`/\`development\` was performed. Existing v1-v4 identity branches were not edited.
- Changes were committed remotely only on this dedicated v5 branch using sequential content updates.

## Implemented

### Custom Workspace roles
- Expanded \`ManageWorkspaceRoles\` to create, update in place, copy and delete custom roles.
- Role update/copy resolves the role only under the exact Tenant + Workspace + role key.
- Existing member/invitation references survive in-place updates; copy receives a fresh UUID and copies no assignments.
- Workspace Owner/Admin checks, active membership checks and actor-held permission delegation checks are enforced at the service boundary.
- Reserved system role names are rejected; duplicate names are checked case-insensitively within the Workspace.
- Removed the initially-added arbitrary 50-role cap; no custom-role quota was defined by the current entitlement catalog.
- Added PATCH update and POST copy endpoints; removed duplicate POST/DELETE role route declarations.
- Added UI controls for create/edit/cancel/copy and retained existing role display/delete flows.
- Added audited role update/copy events with bounded before/after permission snapshots. The audit metadata allowlist, validator and payload size guard were updated consistently.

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

### Documentation
- Added \`docs/security/identity-route-permission-matrix.md\`.
- Added \`docs/security/identity-data-retention-policy.md\`.
- The matrix is an identity-focused source inventory, not yet a full generated matrix for every application route.

## Changed files

- \`app/Http/Controllers/PlatformAdmin/AccountDeletionRequestController.php\` (new)
- \`app/Http/Controllers/Settings/ProfileController.php\`
- \`app/Http/Controllers/Workspaces/WorkspaceMembersController.php\`
- \`app/Models/AccountDeletionRequest.php\` (new)
- \`app/Models/AccountDeletionRequestEvent.php\` (new)
- \`app/Services/Audit/RecordAuditEvent.php\`
- \`app/Services/Identity/AccountDeletionEligibility.php\` (new)
- \`app/Services/Identity/CancelAccountDeletionRequest.php\` (new)
- \`app/Services/Identity/RequestAccountDeletion.php\` (new)
- \`app/Services/Identity/ReviewAccountDeletionRequest.php\` (new)
- \`app/Services/Workspaces/ManageWorkspaceRoles.php\`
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
- \`tests/Feature/Workspaces/WorkspaceOwnershipTransferTest.php\`
- \`tests/Feature/Workspaces/WorkspaceRolesTest.php\`
- \`docs/security/identity-route-permission-matrix.md\` (new)
- \`docs/security/identity-data-retention-policy.md\` (new)

## Migrations

1. \`2026_12_23_130001_create_account_deletion_requests_table.php\`
2. \`2026_12_23_130002_create_account_deletion_request_events_table.php\`

The second migration uses explicit foreign-key name \`acct_del_req_event_request_fk\`; the original generated MySQL name exceeded MySQL's identifier length limit and was corrected before the latest CI attempt.

## Added regression coverage

- \`WorkspaceRolesTest\`: 3 tests for immediate role update resolution, isolated role copy and reserved system names.
- \`WorkspaceOwnershipTransferTest\`: 3 tests for disabled/inactive accounts and sender eligibility changing after a request.
- \`AccountDeletionRequestTest\`: 7 tests for manual-review request, cancellation, unlinked-account behavior, admin workflow, allowlist/self-review rejection and append-only event behavior.
- Total new/extended focused cases: 13.

## Actual CI status — latest code head

For code head \`e5288be3c32f6aebc8f442ee900bc50b8707ea71\`:
- \`tests\` run \`51341570775\`: pending at the last poll; no pass/fail result recorded.
- \`operations-mysql\` run \`51341570719\`: MySQL job in progress at the last poll; no pass/fail result recorded.
- \`security-audit\` run \`51341570817\`: in progress at the last poll; no result recorded.
- Previous exact earlier runs exposed two concrete defects: a doubled namespace separator in one regression-test catch clause and an overlong generated MySQL FK name. Both were corrected in commits before the latest CI run.
- Earlier security audit at code head \`c25851c0982f606e5ca7a816c80f60341920f230\` completed successfully. Its test/MySQL runs were superseded/cancelled by later changes, so that is not final validation.
- No local PHP/PHPUnit/MySQL or frontend build was run in this remote-only session. Do not mark the suite green until the latest exact-head jobs complete.

## Remaining work / limitations

1. Poll exact-head SQLite/quality, MySQL migration + full suite + rollback/reapply and dependency audit; fix real failures without weakening assertions or broad auth protections.
2. Retrieve the exact-head runtime route inventory artifact generated by \`scripts/qa/export-runtime-route-inventory.php\`; update the identity matrix and verify identity routes have controller/service-level authorization, not only middleware.
3. Complete static analysis, frontend build/type validation and relevant targeted regression checks from CI.
4. The central Workspace Permission Catalog exposes a finite list of assignable keys. Workspace-scoped role grants are implemented, but arbitrary administrator-defined new Permission identifiers per Workspace are not implemented; such keys would need real action consumers and a catalog/schema/UI design.
5. The permission resolver currently reads grants directly from the database, so there is no permission cache to invalidate.
6. No account anonymization or automatic deletion of linked accounts is implemented. Legal/product retention decisions and shared-data ownership rules must be approved before any irreversible erasure workflow is added.
7. No permanent Workspace deletion is added; the existing archive/restore flow retains data.

## Exact next step

Check Actions runs \`51341570775\`, \`51341570719\` and \`51341570817\` for the exact current code head. If they fail, inspect job logs, fix the narrow cause on this branch, and rerun. On successful full validation, obtain the runtime route inventory artifact and refresh both checkpoints. Never integrate this branch without separate explicit Moein approval.
